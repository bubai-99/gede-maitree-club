<?php

namespace App\Push;

/**
 * What a notification says: a title, a line of text, the page it opens, and a tag (a newer
 * message with the same tag replaces the older one on the phone instead of piling up).
 */
final readonly class PushMessage
{
    public function __construct(
        public string $title,
        public string $body,
        public string $url,
        public ?string $tag = null,
    ) {}

    public function toJson(): string
    {
        return (string) json_encode([
            'title' => mb_substr($this->title, 0, 100),
            'body' => mb_substr($this->body, 0, 240),
            'url' => $this->url,
            'tag' => $this->tag,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
