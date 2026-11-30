<?php

declare(strict_types=1);

namespace Gowa\Sdk\Webhook;

use Gowa\Sdk\Webhook\Dto\IncomingAck;
use Gowa\Sdk\Webhook\Dto\IncomingMessage;
use Gowa\Sdk\Webhook\Dto\IncomingReaction;

final class WebhookParser
{
    /**
     * Parse raw json payload or array into structured event object
     *
     * @param string|array<string, mixed> $rawPayload
     */
    public static function parse(string|array $rawPayload): WebhookEvent
    {
        $payload = is_string($rawPayload)
            ? (json_decode($rawPayload, true) ?? [])
            : $rawPayload;

        if (! is_array($payload)) {
            $payload = [];
        }

        $eventString = (string) ($payload['event'] ?? '');
        $event = Event::tryFromValue($eventString);
        $eventId = self::extractEventId($payload, $eventString);

        $parsedData = match ($event) {
            Event::Message         => IncomingMessage::fromPayload($payload),
            Event::MessageAck      => IncomingAck::fromPayload($payload),
            Event::MessageReaction => IncomingReaction::fromPayload($payload),
            default                => $payload['payload'] ?? $payload,
        };

        return new WebhookEvent(
            event: $event,
            eventId: $eventId,
            data: $parsedData,
            raw: $payload,
            deviceId: self::nonEmptyString($payload['device_id'] ?? null),
            sessionId: self::nonEmptyString($payload['session_id'] ?? null),
        );
    }

    /**
     * Extract a stable deduplication ID for the webhook event.
     *
     * Message IDs are only unique per account: two devices in the same group
     * receive the same message ID. When the envelope names the emitting slot
     * (session_id, else device_id) the ID is scoped to it, so one device's
     * event never deduplicates another's.
     *
     * @param array<string, mixed> $payload
     */
    public static function extractEventId(array $payload, string $eventString): ?string
    {
        $event = (string) ($payload['event'] ?? $eventString);
        $body = (array) ($payload['payload'] ?? []);

        $id = self::localEventId($event, $body);
        if ($id === null) {
            return null;
        }

        $scope = self::nonEmptyString($payload['session_id'] ?? null)
            ?? self::nonEmptyString($payload['device_id'] ?? null);

        return $scope === null ? $id : "{$scope}/{$id}";
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function localEventId(string $event, array $body): ?string
    {
        if ($event === 'message.ack') {
            $ids = $body['ids'] ?? null;
            $receipt = (string) ($body['receipt_type'] ?? '');

            if (! is_array($ids) || $ids === [] || $receipt === '') {
                return null;
            }

            $id = 'ack:' . implode(',', array_map('strval', $ids)) . ":{$receipt}";

            // In a group each participant sends its own receipt for the same IDs.
            $from = self::nonEmptyString($body['from'] ?? null);

            return $from === null ? $id : "{$id}:{$from}";
        }

        $id = self::nonEmptyString($body['id'] ?? null)
            ?? ($event === 'message.deleted' ? self::nonEmptyString($body['deleted_message_id'] ?? null) : null);

        return $id === null ? null : "{$event}:{$id}";
    }

    private static function nonEmptyString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
