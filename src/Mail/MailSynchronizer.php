<?php

declare(strict_types=1);

namespace App\Mail;

use App\Entity\Attachment;
use App\Entity\MailAccount;
use App\Entity\Message;
use App\Enum\MessageEventType;
use App\Enum\MessageFolder;
use App\Notification\ActivityNotifier;
use App\Repository\BlockedSenderRepository;
use App\Repository\MailRuleRepository;
use App\Repository\MessageRepository;
use App\Service\Absences;
use App\Service\AttachmentStorage;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Imports new messages of a mail account into the database.
 */
final readonly class MailSynchronizer
{
    public function __construct(
        private ActivityNotifier $notifier,
        private MailboxReader $reader,
        private MessageParser $parser,
        private MessageRepository $messages,
        private MailRuleRepository $rules,
        private BlockedSenderRepository $blockedSenders,
        private AttachmentStorage $storage,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
        private MailReplies $replies,
        private Absences $absences,
    ) {
    }

    /**
     * @return int number of imported messages
     */
    public function sync(MailAccount $account, int $limit = 200): int
    {
        try {
            $result = $this->reader->fetchNew($account, $limit);
        } catch (\Throwable $e) {
            $this->logger->warning('Mail sync failed for account {id}: {error}', ['id' => $account->getId(), 'error' => $e->getMessage()]);
            $account->markSynced(mb_substr($e->getMessage(), 0, 1000));
            $this->em->flush();

            return 0;
        }

        $imported = 0;
        $fresh = [];
        // the first fetch of an account brings old mail, which is no news
        $initial = null === $account->getLastUid();
        $lastUid = $account->getUidValidity() === $result->uidValidity ? $account->getLastUid() : null;
        foreach ($result->messages as $uid => $raw) {
            $lastUid = max($lastUid ?? 0, $uid);
            try {
                $message = $this->import($account, $uid, $raw);
                if (null !== $message) {
                    ++$imported;
                    if (!$message->isSpam() && !$message->isDone() && MessageFolder::Inbox === $message->getFolder()) {
                        $fresh[] = $message;
                    }
                }
            } catch (\Throwable $e) {
                $this->logger->error('Could not import message {uid} of account {id}: {error}', ['uid' => $uid, 'id' => $account->getId(), 'error' => $e->getMessage()]);
            }
        }

        $account->setSyncPosition($result->uidValidity, $lastUid);
        $account->markSynced();
        $this->em->flush();
        if (!$initial) {
            $this->notifier->newMail($account, $fresh);
        }

        return $imported;
    }

    /**
     * @return Message|null the stored message, null if it was already there
     */
    private function import(MailAccount $account, int $uid, string $raw): ?Message
    {
        $parsed = $this->parser->parse($raw);
        if ($this->messages->existsForAccount((int) $account->getId(), $parsed->messageId, $uid)) {
            return null;
        }
        // test mail of the plus-address check and answers to notifications by email
        if ($this->replies->intercept($account, $parsed)) {
            return null;
        }

        $message = (new Message())
            ->setMailAccount($account)
            ->setFolder(MessageFolder::Inbox)
            ->setImapUid($uid)
            ->setMessageIdHeader($parsed->messageId)
            ->setInReplyTo($parsed->inReplyTo)
            ->setReferencesHeader($parsed->references)
            ->setFrom($parsed->fromAddress, $parsed->fromName)
            ->setReplyToAddress($parsed->replyTo)
            ->setToRecipients($parsed->to)
            ->setCcRecipients($parsed->cc)
            ->setSubject($parsed->subject)
            ->setDate($parsed->date)
            ->setBody($parsed->text, $parsed->html);

        foreach ($parsed->attachments as $file) {
            $message->addAttachment(new Attachment(
                $message,
                $file['filename'],
                $file['mimeType'],
                \strlen($file['content']),
                $this->storage->store($file['content']),
                null === $file['contentId'] ? null : trim($file['contentId'], '<>'),
            ));
        }

        // Conversation: join the thread of the message this one answers, if known
        $parentKey = null === $parsed->inReplyTo ? null : $this->messages->findThreadKey($account->getOrganization(), $parsed->inReplyTo);
        $message->setThreadKey($parentKey ?? $message->deriveThreadKey());

        $this->applyDeliveryReport($account, $message, $parsed);

        // Spam is imported but only shown in the spam folder; rules and notifications are skipped
        if ($parsed->spamFlagged) {
            $message->setSpam(true)->log(MessageEventType::Spam, null, 'X-Spam-Flag');
        } elseif ($this->blockedSenders->isBlocked($account->getOrganization(), $parsed->fromAddress)) {
            $message->setSpam(true)->log(MessageEventType::Blocked, null, $parsed->fromAddress);
        } else {
            $this->applyRules($account, $message);
        }

        $this->em->persist($message);
        $this->em->flush();
        if (!$message->isSpam() && !$message->isDone() && !$message->getAssignees()->isEmpty()) {
            $this->notifier->messageAssigned($message, $message->getAssignees(), null);
            $this->em->flush();
        }

        return $message;
    }

    /**
     * "Undelivered Mail Returned to Sender": noted at the mail it is about and told to its author.
     * The report itself stays in the inbox, in the same conversation.
     */
    private function applyDeliveryReport(MailAccount $account, Message $message, ParsedMessage $parsed): void
    {
        $report = $parsed->deliveryReport;
        $sent = null === $report ? null : $this->messages->findReported($account, $report);
        if (null === $report || null === $sent) {
            return;
        }
        $message->setThreadKey($sent->getThreadKey() ?? $message->getThreadKey());
        $failed = false;
        foreach ($report->recipients as $recipient) {
            if ('failed' === $recipient['action']) {
                $sent->addDeliveryProblem($recipient['address'], $recipient['reason'])->log(MessageEventType::Bounced, null, $recipient['address']);
                $failed = true;
            } elseif ('delayed' === $recipient['action']) {
                $sent->addDeliveryProblem($recipient['address'], $recipient['reason'], false)->log(MessageEventType::Delayed, null, $recipient['address']);
            } else {
                $sent->clearDeliveryProblem($recipient['address']);
            }
        }
        if ($failed) {
            $this->notifier->undelivered($sent);
        }
    }

    /**
     * Rules of the organization (Postfach-Regeln): first matching rule per property wins.
     */
    private function applyRules(MailAccount $account, Message $message): void
    {
        foreach ($this->rules->findForOrganization($account->getOrganization(), true) as $rule) {
            if (!$rule->matches($message)) {
                continue;
            }
            if (null !== $rule->getProject()) {
                $message->addProject($rule->getProject());
            }
            foreach ($rule->getAssignees() as $assignee) {
                $this->absences->assign($message, $assignee, null, false);
            }
            if ($rule->isMarkDone() && !$message->isDone()) {
                $message->markDone(null);
            }
            $message->log(MessageEventType::Rule, null, $rule->getName());
        }
    }
}
