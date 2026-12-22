<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * What an answer by email to a notification becomes (Entscheidung 115).
 */
enum MailReplyKind: string
{
    case MessageComment = 'message_comment';
    case ProjectComment = 'project_comment';
    case FileComment = 'file_comment';
    case ContactComment = 'contact_comment';
    case WikiComment = 'wiki_comment';
    /** Comment on a task or event */
    case CalendarComment = 'calendar_comment';
    /** Reply in a topic of the internal forum (or the topic it was taken over to) */
    case ForumTopic = 'forum_topic';
    /** Reply to a post in the forum of the public page */
    case CommunityPost = 'community_post';
    /** Answer to a direct message, to its author and the other recipients */
    case DirectMessage = 'direct_message';
}
