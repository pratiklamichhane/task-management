<?php

namespace App\Services;

use App\Models\Attachment;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\MarkdownConverter;

class Markdown
{
    /**
     * @param  iterable<int, Attachment>  $attachments
     * @param  list<string>  $usernames
     */
    public function toHtml(?string $markdown, iterable $attachments = [], array $usernames = []): string
    {
        if ($markdown === null || trim($markdown) === '') {
            return '';
        }

        if ($this->isRichHtml($markdown)) {
            $html = $this->rewriteAttachments($markdown, $attachments);
            $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
            $html = $this->linkMentionsHtml($html, $usernames);

            return $this->sanitizeHtml($html);
        }

        $markdown = $this->rewriteAttachments($markdown, $attachments);
        $markdown = $this->linkMentions($markdown, $usernames);

        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new AutolinkExtension);
        $converter = new MarkdownConverter($environment);

        return $converter->convert($markdown)->getContent();
    }

    /**
     * @param  iterable<int, Attachment>  $attachments
     */
    private function rewriteAttachments(string $markdown, iterable $attachments): string
    {
        foreach ($attachments as $attachment) {
            if ($attachment->download_status !== 'stored' || ! $attachment->trello_attachment_id) {
                continue;
            }

            $local = route('attachments.show', $attachment, false);
            $id = preg_quote($attachment->trello_attachment_id, '#');
            $markdown = preg_replace(
                '#https://trello\.com/[^\s)]+/attachments/'.$id.'/[^\s)]+#i',
                $local,
                $markdown
            ) ?? $markdown;
        }

        return $markdown;
    }

    /**
     * @param  list<string>  $usernames
     */
    private function linkMentions(string $markdown, array $usernames): string
    {
        usort($usernames, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        foreach ($usernames as $username) {
            if ($username === '') {
                continue;
            }

            $markdown = preg_replace(
                '/(^|[^\w@])@'.preg_quote($username, '/').'\b/iu',
                '$1[@'.$username.']('.url('/members/'.$username).')',
                $markdown
            ) ?? $markdown;
        }

        return $markdown;
    }

    private function isRichHtml(string $value): bool
    {
        return (bool) preg_match('/<(p|ul|ol|h[1-3]|blockquote|pre|img)\b/i', $value);
    }

    /**
     * @param  list<string>  $usernames
     */
    private function linkMentionsHtml(string $html, array $usernames): string
    {
        usort($usernames, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        foreach ($usernames as $username) {
            if ($username === '') {
                continue;
            }

            $href = e(url('/members/'.$username));
            $label = e('@'.$username);
            $html = preg_replace(
                '/(^|[^\w@])@'.preg_quote($username, '/').'\b/iu',
                '$1<a href="'.$href.'">'.$label.'</a>',
                $html
            ) ?? $html;
        }

        return $html;
    }

    private function sanitizeHtml(string $html): string
    {
        $html = strip_tags($html, '<p><br><strong><b><em><i><u><s><del><ul><ol><li><code><pre><a><h1><h2><h3><blockquote><hr><img>');
        $html = preg_replace_callback(
            '/<img\b[^>]*>/i',
            fn (array $tag) => preg_match('#\ssrc\s*=\s*([\'"]?)(/attachments/\d+)\1(?=[\s/>])#i', $tag[0], $src)
                ? '<img src="'.$src[2].'" alt="">'
                : '',
            $html
        ) ?? $html;
        $html = preg_replace('/\s(on\w+|style)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;

        return preg_replace('/\s(href|src)\s*=\s*([\'"])\s*(javascript|data):[^\'"]*\2/i', '', $html) ?? $html;
    }
}
