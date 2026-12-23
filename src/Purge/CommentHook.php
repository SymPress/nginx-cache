<?php

declare(strict_types=1);

namespace SymPress\NginxCache\Purge;

/** Reads the comments out of the arguments of WordPress comment hooks. */
final class CommentHook
{
    /**
     * @param array<mixed> $arguments
     * @return list<int>
     */
    public static function postIds(string $hook, array $arguments): array
    {
        return array_values(array_unique(array_map(static fn (object $comment): int => (int) ($comment->comment_post_ID ?? 0), self::comments($hook, $arguments))));
    }

    /**
     * Pages show approved comments only. Spam and pending comments must not let visitors empty the cache.
     *
     * @param array<mixed> $arguments
     */
    public static function changesApprovedComment(string $hook, array $arguments): bool
    {
        return match ($hook) {
            'comment_post'              => in_array($arguments[1] ?? 1, [1, '1', 'approved'], true),
            'transition_comment_status' => in_array('approved', [$arguments[0] ?? null, $arguments[1] ?? null], true),
            // The transition hook reports a comment that was approved before.
            'wp_set_comment_status'     => in_array($arguments[1] ?? null, [1, '1', 'approve'], true),
            default                     => array_any(self::comments($hook, $arguments), static fn (object $comment): bool => (string) ($comment->comment_approved ?? '') === '1'),
        };
    }

    /**
     * @param array<mixed> $arguments
     * @return list<object>
     */
    private static function comments(string $hook, array $arguments): array
    {
        if ($hook === 'transition_comment_status') {
            $comment = $arguments[2] ?? null;
            return is_object($comment) && isset($comment->comment_post_ID) ? [$comment] : [];
        }
        if (!in_array($hook, ['comment_post', 'edit_comment', 'delete_comment', 'wp_set_comment_status', 'clean_comment_cache'], true)) {
            return [];
        }
        $comments = [];
        foreach ((array) ($arguments[0] ?? []) as $commentId) {
            $comment = function_exists('get_comment') ? get_comment((int) $commentId) : null;
            if (!is_object($comment)) {
                $comment = $arguments[1] ?? null;
            }
            if (!is_object($comment) || !isset($comment->comment_post_ID)) {
                continue;
            }

            $comments[] = $comment;
        }
        return $comments;
    }
}
