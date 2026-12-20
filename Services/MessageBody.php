<?php

namespace Modules\KapsoWhatsApp\Services;

class MessageBody
{
    /**
     * Extracts the human-readable text of a Kapso message payload, inbound
     * or outbound alike: the message's own text (see text()), or else a
     * translatable placeholder naming the message type, so a caption-less
     * photo or an unsupported type never leaves an essentially blank thread.
     *
     * Shared by ProcessInboundMessage (inbound customer messages) and
     * ReconcileOutboundMessage (foreign sends and delivery failures): the
     * shape of `message.text.body` / `message.kapso.content` / `message.type`
     * is identical for both directions, so the same URL-avoidance rule
     * applies to a foreign media send too.
     */
    public static function extract(array $message): string
    {
        $text = self::text($message);

        return $text !== null ? $text : self::placeholder($message);
    }

    /**
     * The words the message itself carries, or null when it has none.
     * Prefers the typed text; falls back to Kapso's rendered representation
     * (`kapso.content`), so types like location or contacts still read as
     * something.
     *
     * `kapso.content` is trusted ONLY for non-media messages. For a media
     * message (`kapso.has_media` true), Kapso's own rendering of `content`
     * is "<description> ... URL: <temporary signed link>" -- a link that
     * expires and is useless to an agent besides, and redundant with the
     * attachment already on the thread. Media messages therefore skip
     * `content` entirely and use the caption instead (from the type-keyed
     * field, e.g. `message.image.caption`, falling back to
     * `kapso.message_type_data.caption`); without a caption they have no
     * text.
     *
     * A message Cloud API does not pass on (`type` "unsupported", e.g. a
     * poll) has no text either: Kapso renders it as Meta's error,
     * "[Unsupported message - Error 131051]: Message type unknown", which
     * is nothing the sender wrote.
     */
    public static function text(array $message): ?string
    {
        $text = $message['text']['body'] ?? null;

        if (self::filled($text)) {
            return (string) $text;
        }

        $type = self::type($message);

        if ($type === 'unsupported') {
            return null;
        }

        if (!empty($message['kapso']['has_media'])) {
            $typed   = $message[$type] ?? null;
            $caption = (is_array($typed) ? ($typed['caption'] ?? null) : null)
                ?? ($message['kapso']['message_type_data']['caption'] ?? null);

            return self::filled($caption) ? (string) $caption : null;
        }

        $content = $message['kapso']['content'] ?? null;

        return self::filled($content) ? (string) $content : null;
    }

    protected static function placeholder(array $message): string
    {
        $type = self::type($message);

        if ($type === 'unsupported') {
            $unsupported = $message['unsupported']['type'] ?? null;

            return __('WhatsApp message of a type WhatsApp does not pass on: :type', [
                'type' => self::filled($unsupported) ? (string) $unsupported : 'unknown',
            ]);
        }

        return __('WhatsApp message: :type', ['type' => $type]);
    }

    protected static function type(array $message): string
    {
        $type = $message['type'] ?? null;

        return is_scalar($type) ? (string) $type : 'unknown';
    }

    protected static function filled($value): bool
    {
        return is_scalar($value) && trim((string) $value) !== '';
    }
}
