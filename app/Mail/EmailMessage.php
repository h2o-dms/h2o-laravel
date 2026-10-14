<?php

namespace App\Mail;

use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final class EmailMessage
{
    public static function html(?string $content): string
    {
        $content = trim($content ?? '');
        if ($content === '') {
            return '';
        }
        if ($content === strip_tags($content)) {
            $content = '<p>'.str_replace(["\r\n", "\r", "\n"], '<br>', e($content)).'</p>';
        }
        $config = (new HtmlSanitizerConfig)->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])->withMaxInputLength(100000);
        foreach (['p', 'br', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'blockquote', 'h1', 'h2', 'h3'] as $element) {
            $config = $config->allowElement($element);
        }
        $config = $config->allowElement('a', ['href', 'title'])->forceAttribute('a', 'rel', 'noopener noreferrer');

        return (new HtmlSanitizer($config))->sanitize($content);
    }

    public static function plainText(?string $html): string
    {
        $html = preg_replace('/<br\s*\/?>|<\/(?:p|div|li|h[1-3]|blockquote)>/i', "\n", $html ?? '');

        return trim(str_replace("\u{00a0}", ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    public static function content(?string $content, string $field, bool $required = true): string
    {
        $html = self::html($content);
        if ($required && self::plainText($html) === '') {
            throw ValidationException::withMessages([$field => 'Please enter a message.']);
        }

        return $html;
    }

    public static function attachmentRules(): array
    {
        $types = 'pdf,jpg,jpeg,png,gif,webp,txt,csv,xls,xlsx,doc,docx,zip';

        return [
            'attachments' => ['nullable', 'array', 'max:10', function ($attribute, $files, $fail): void {
                if (is_array($files) && array_sum(array_map(fn ($file) => $file instanceof UploadedFile && $file->isValid() ? $file->getSize() : 0, $files)) > 10 * 1024 * 1024) {
                    $fail('Attachments must not exceed 10 MB in total.');
                }
            }],
            'attachments.*' => ['required', 'file', 'max:10240', 'mimes:'.$types, 'extensions:'.$types],
        ];
    }

    /** @param array<UploadedFile> $files */
    public static function attachmentMetadata(array $files): array
    {
        return array_map(fn (UploadedFile $file) => ['name' => self::filename($file), 'size' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath())], $files);
    }

    /** @param array<UploadedFile> $files */
    public static function attachments(array $files): array
    {
        return array_map(fn (UploadedFile $file) => Attachment::fromPath($file->getRealPath())
            ->as(self::filename($file))->withMime($file->getMimeType() ?: 'application/octet-stream'), $files);
    }

    private static function filename(UploadedFile $file): string
    {
        return mb_substr(preg_replace('/[\x00-\x1f\x7f]/', '_', basename(str_replace('\\', '/', $file->getClientOriginalName()))), 0, 255);
    }
}
