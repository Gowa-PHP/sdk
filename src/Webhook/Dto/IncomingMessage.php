<?php

declare(strict_types=1);

namespace Gowa\Sdk\Webhook\Dto;

use Closure;
use Gowa\Sdk\Dto\ContactCard;
use Gowa\Sdk\Dto\EventPayload;
use Gowa\Sdk\Dto\LiveLocationPayload;
use Gowa\Sdk\Dto\LocationPayload;
use Gowa\Sdk\Dto\OrderPayload;
use Gowa\Sdk\Dto\PollPayload;
use Gowa\Sdk\Webhook\MessageType;

final class IncomingMessage
{
    private bool $handled = false;

    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $id,
        public readonly string $chatId,
        public readonly string $phone,
        public readonly ?string $senderName,
        public readonly bool $isEcho,
        public readonly string $type,
        public readonly ?string $body,
        public readonly ?string $quotedMessageId = null,
        public readonly ?string $timestamp = null,
        public readonly bool $isGroup = false,
        public readonly array $raw = [],
        public readonly ?array $referral = null,
        public readonly ?string $from = null,
        public readonly ?string $fromLid = null,
        public readonly ?string $chatLid = null,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): ?self
    {
        $body = (array) ($payload['payload'] ?? $payload);
        $id = (string) ($body['id'] ?? '');
        $chat = (string) ($body['chat_id'] ?? '');

        if ($id === '' || $chat === '') {
            return null;
        }

        $atPos = strpos($chat, '@');
        $phone = $atPos === false ? $chat : substr($chat, 0, $atPos);

        $senderName = $body['sender_display_name'] ?? $body['from_name'] ?? null;
        $type = self::extractType($body);
        $text = self::extractBody($body, $type);

        $referralCandidates = [
            $body['referral_metadata'] ?? null,
            $body['referral'] ?? null,
            $payload['referral_metadata'] ?? null,
            $payload['referral'] ?? null,
        ];
        $referral = null;
        foreach ($referralCandidates as $candidate) {
            if (is_array($candidate) && $candidate !== [] && ! array_is_list($candidate)) {
                $referral = $candidate;
                break;
            }
            if (is_string($candidate) && trim($candidate) !== '') {
                $decoded = json_decode($candidate, true);
                if (is_array($decoded) && $decoded !== [] && ! array_is_list($decoded)) {
                    $referral = $decoded;
                    break;
                }
            }
        }

        return new self(
            id: $id,
            chatId: $chat,
            phone: $phone,
            senderName: is_string($senderName) && $senderName !== '' ? $senderName : null,
            isEcho: (bool) ($body['is_from_me'] ?? false),
            type: $type,
            body: $text,
            quotedMessageId: is_string($body['replied_to_id'] ?? null) ? (string) $body['replied_to_id'] : null,
            timestamp: is_string($body['timestamp'] ?? null) ? (string) $body['timestamp'] : null,
            isGroup: str_ends_with($chat, '@g.us'),
            referral: $referral,
            raw: $payload,
            from: self::optionalString($body['from'] ?? null),
            fromLid: self::optionalString($body['from_lid'] ?? null),
            chatLid: self::optionalString($body['chat_lid'] ?? null),
        );
    }

    /**
     * Phone number of the participant who sent the message.
     *
     * $phone comes from chat_id, which in a group is the group itself. This
     * reads the sender's JID (from), without device suffix. It returns null
     * when the sender is known only by a LID, which is not a phone number, and
     * for the account's own messages that carry no from.
     */
    public function senderPhone(): ?string
    {
        if ($this->from === null || ! str_ends_with($this->from, '@s.whatsapp.net')) {
            // In a direct chat the contact is the sender, unless this is the
            // account's own message (an echo), whose sender is not the chat.
            return $this->from === null && ! $this->isEcho && ! $this->isGroup && str_ends_with($this->chatId, '@s.whatsapp.net')
                ? $this->phone
                : null;
        }

        $user = substr($this->from, 0, (int) strpos($this->from, '@'));
        $colon = strpos($user, ':');

        return $colon === false ? $user : substr($user, 0, $colon);
    }

    public function isLocation(): bool
    {
        return in_array($this->type, ['location', 'live_location'], true);
    }

    public function isLiveLocation(): bool
    {
        return $this->type === 'live_location';
    }

    public function location(): ?LocationPayload
    {
        $body = $this->payloadBody();
        $data = $body['location'] ?? $body['live_location'] ?? $this->raw['location'] ?? $this->raw['live_location'] ?? null;

        if (! is_array($data)) {
            return null;
        }

        return LocationPayload::fromArray($data);
    }

    public function liveLocation(): ?LiveLocationPayload
    {
        $body = $this->payloadBody();
        $data = $body['live_location'] ?? $this->raw['live_location'] ?? null;

        if (! is_array($data)) {
            return null;
        }

        return LiveLocationPayload::fromArray($data);
    }

    public function isPoll(): bool
    {
        return $this->type === 'poll';
    }

    public function poll(): ?PollPayload
    {
        $body = $this->payloadBody();
        $data = $body['poll'] ?? $this->raw['poll'] ?? null;

        if (! is_array($data)) {
            return null;
        }

        return PollPayload::fromArray($data);
    }

    public function isEvent(): bool
    {
        return $this->type === 'event';
    }

    public function event(): ?EventPayload
    {
        $body = $this->payloadBody();
        $data = $body['event_message'] ?? (isset($body['event']) && is_array($body['event']) ? $body['event'] : null)
            ?? $this->raw['event_message'] ?? (isset($this->raw['event']) && is_array($this->raw['event']) ? $this->raw['event'] : null);

        if (! is_array($data)) {
            return null;
        }

        return EventPayload::fromArray($data);
    }

    public function isOrder(): bool
    {
        return $this->type === 'order';
    }

    public function order(): ?OrderPayload
    {
        $body = $this->payloadBody();
        $data = $body['order'] ?? $this->raw['order'] ?? null;

        if (! is_array($data)) {
            return null;
        }

        return OrderPayload::fromArray($data);
    }

    public function isContact(): bool
    {
        return in_array($this->type, ['contact', 'contacts_array'], true);
    }

    public function contact(): ?ContactCard
    {
        $contacts = $this->contacts();

        return $contacts[0] ?? null;
    }

    /**
     * @return list<ContactCard>
     */
    public function contacts(): array
    {
        $body = $this->payloadBody();
        $data = $body['contact'] ?? $body['contacts_array'] ?? $this->raw['contact'] ?? $this->raw['contacts_array'] ?? null;

        if (! is_array($data)) {
            return [];
        }

        if (
            isset($data['displayName'])
            || isset($data['display_name'])
            || isset($data['name'])
            || isset($data['vcard'])
        ) {
            $card = ContactCard::fromArray($data);

            return $card !== null ? [$card] : [];
        }

        $cards = [];
        foreach ($data as $item) {
            if (is_array($item)) {
                $card = ContactCard::fromArray($item);
                if ($card !== null) {
                    $cards[] = $card;
                }
            }
        }

        return $cards;
    }

    public function isInteractive(): bool
    {
        return in_array($this->type, ['interactive', 'list'], true);
    }

    public function isVideoNote(): bool
    {
        return $this->type === 'video_note';
    }

    public function isMedia(): bool
    {
        return in_array($this->type, ['image', 'video', 'video_note', 'audio', 'document', 'sticker'], true);
    }

    public function isReferral(): bool
    {
        return ! empty($this->referral);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function referral(): ?array
    {
        return $this->referral;
    }

    public function isHandled(): bool
    {
        return $this->handled;
    }

    public function messageType(): MessageType
    {
        return MessageType::tryFromValue($this->type);
    }

    public function when(MessageType|string $type, Closure $handler): self
    {
        if ($this->handled) {
            return $this;
        }

        $target = is_string($type) ? MessageType::tryFromValue($type) : $type;

        $matches = match ($target) {
            MessageType::Interactive => $this->isInteractive(),
            MessageType::List        => $this->isInteractive(),
            default                  => $this->messageType() === $target,
        };

        if (! $matches) {
            return $this;
        }

        $payload = $this->resolveTypePayload($target);

        if ($payload !== null) {
            $this->handled = true;
            $handler($payload, $this);
        }

        return $this;
    }

    public function whenText(Closure $handler): self
    {
        return $this->when(MessageType::Text, $handler);
    }

    public function whenLiveLocation(Closure $handler): self
    {
        return $this->when(MessageType::LiveLocation, $handler);
    }

    public function whenLocation(Closure $handler): self
    {
        return $this->when(MessageType::Location, $handler);
    }

    public function whenPoll(Closure $handler): self
    {
        return $this->when(MessageType::Poll, $handler);
    }

    public function whenEvent(Closure $handler): self
    {
        return $this->when(MessageType::Event, $handler);
    }

    public function whenOrder(Closure $handler): self
    {
        return $this->when(MessageType::Order, $handler);
    }

    public function whenContact(Closure $handler): self
    {
        return $this->when(MessageType::Contact, $handler);
    }

    public function whenContacts(Closure $handler): self
    {
        return $this->when(MessageType::ContactsArray, $handler);
    }

    public function whenMedia(Closure $handler): self
    {
        if ($this->handled || ! $this->isMedia()) {
            return $this;
        }

        $media = $this->mediaPayload();
        $this->handled = true;
        $handler($media, $this);

        return $this;
    }

    public function otherwise(Closure $handler): self
    {
        if (! $this->handled) {
            $this->handled = true;
            $handler($this);
        }

        return $this;
    }

    /**
     * The media object of the message, normalised across GOWA's shapes.
     *
     * With WHATSAPP_AUTO_DOWNLOAD_MEDIA (GOWA's default) the media key holds the
     * stored file path as a string, or {path, caption} when there is a caption.
     * Without it, the key holds {url, caption}. Fields of payload.media_info
     * (mime_type, file_name, file_length, ptt, seconds, ...) are added when the
     * media object does not already carry them.
     *
     * @return array<string, mixed>
     */
    public function mediaPayload(): array
    {
        if (! $this->isMedia()) {
            return [];
        }

        $body = $this->payloadBody();
        $media = $body[$this->type] ?? $this->raw[$this->type] ?? null;

        if (is_string($media)) {
            $media = $media === '' ? [] : ['path' => $media];
        }

        if (! is_array($media)) {
            $media = [];
        }

        return $media + $this->mediaInfo();
    }

    /**
     * payload.media_info: metadata GOWA sends for image, video, video note,
     * audio, document and sticker messages, whether or not media is downloaded.
     *
     * @return array<string, mixed>
     */
    public function mediaInfo(): array
    {
        $info = $this->payloadBody()['media_info'] ?? null;

        return is_array($info) ? $info : [];
    }

    /**
     * Path of the file GOWA stored when auto-download is on, relative to GOWA's
     * base URL (served under /statics).
     */
    public function mediaPath(): ?string
    {
        $path = $this->mediaPayload()['path'] ?? null;

        return is_string($path) && $path !== '' ? $path : null;
    }

    /**
     * Download URL on WhatsApp's CDN, present only when auto-download is off.
     * The file there is encrypted; fetch it through GOWA instead.
     */
    public function mediaUrl(): ?string
    {
        $url = $this->mediaPayload()['url'] ?? null;

        return is_string($url) && $url !== '' ? $url : null;
    }

    public function mediaMimeType(): ?string
    {
        $media = $this->mediaPayload();
        $mime = $media['mime_type'] ?? $media['mimetype'] ?? null;

        return is_string($mime) && $mime !== '' ? $mime : null;
    }

    public function isVoiceNote(): bool
    {
        return $this->type === 'audio' && (bool) ($this->mediaPayload()['ptt'] ?? false);
    }

    private function resolveTypePayload(MessageType $type): mixed
    {
        return match ($type) {
            MessageType::LiveLocation  => $this->liveLocation(),
            MessageType::Location      => $this->location(),
            MessageType::Poll          => $this->poll(),
            MessageType::Event         => $this->event(),
            MessageType::Order         => $this->order(),
            MessageType::Contact       => $this->contact(),
            MessageType::ContactsArray => $this->contacts(),
            MessageType::Text          => is_string($this->body) && $this->body !== '' ? $this->body : null,
            MessageType::Image,
            MessageType::Video,
            MessageType::VideoNote,
            MessageType::Audio,
            MessageType::Document,
            MessageType::Sticker => $this->mediaPayload(),
            MessageType::Interactive,
            MessageType::List    => $this->payloadBody()[$this->type] ?? [],
            MessageType::Unknown => $this,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadBody(): array
    {
        if (isset($this->raw['payload']) && is_array($this->raw['payload'])) {
            return $this->raw['payload'];
        }

        return $this->raw;
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function extractType(array $body): string
    {
        foreach ([
            'image',
            'video',
            'video_note',
            'audio',
            'document',
            'sticker',
            'location',
            'live_location',
            'contact',
            'contacts_array',
            'poll',
            'order',
            'list',
            'interactive',
        ] as $key) {
            if (isset($body[$key])) {
                return $key;
            }
        }

        if (isset($body['event_message']) || (isset($body['event']) && is_array($body['event']))) {
            return 'event';
        }

        return 'text';
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function extractBody(array $body, string $type): ?string
    {
        $text = $body['body'] ?? null;

        if (is_string($text) && $text !== '') {
            return $text;
        }

        if ($type === 'text') {
            return null;
        }

        if ($type === 'poll') {
            $poll = $body['poll'] ?? null;
            if (is_array($poll) && is_string($poll['question'] ?? null) && $poll['question'] !== '') {
                return $poll['question'];
            }
        }

        if ($type === 'event') {
            $event = $body['event_message'] ?? (isset($body['event']) && is_array($body['event']) ? $body['event'] : null);
            if (is_array($event) && is_string($event['name'] ?? $event['title'] ?? null)) {
                return $event['name'] ?? $event['title'];
            }
        }

        if ($type === 'order') {
            $order = $body['order'] ?? null;
            if (is_array($order) && is_string($order['order_title'] ?? $order['title'] ?? null)) {
                return $order['order_title'] ?? $order['title'];
            }
        }

        $media = $body[$type] ?? null;

        if (is_array($media) && is_string($media['caption'] ?? null) && $media['caption'] !== '') {
            return $media['caption'];
        }

        return null;
    }

    private static function optionalString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
