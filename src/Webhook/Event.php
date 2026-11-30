<?php

declare(strict_types=1);

namespace Gowa\Sdk\Webhook;

enum Event: string
{
    case Message = 'message';
    case MessageReaction = 'message.reaction';
    case MessageRevoked = 'message.revoked';
    case MessageEdited = 'message.edited';
    case MessageAck = 'message.ack';
    case MessageDeleted = 'message.deleted';
    case ChatPresence = 'chat_presence';
    case Presence = 'presence';
    case GroupParticipants = 'group.participants';
    case GroupInfo = 'group.info';
    case GroupJoined = 'group.joined';
    case LabelEdit = 'label.edit';
    case LabelAssociation = 'label.association';
    case NewsletterJoined = 'newsletter.joined';
    case NewsletterLeft = 'newsletter.left';
    case NewsletterMessage = 'newsletter.message';
    case NewsletterMute = 'newsletter.mute';
    case CallOffer = 'call.offer';
    case DeviceLoggedOut = 'device.logged_out';
    case DeviceTemporaryBan = 'device.temporary_ban';
    case DeviceReachoutTimelock = 'device.reachout_timelock';
    case Unknown = 'unknown';

    /**
     * Events GOWA emits about the device itself rather than a chat.
     */
    public function isDeviceEvent(): bool
    {
        return in_array($this, [self::DeviceLoggedOut, self::DeviceTemporaryBan, self::DeviceReachoutTimelock], true);
    }

    public static function tryFromValue(string $value): self
    {
        return self::tryFrom(strtolower($value)) ?? self::Unknown;
    }
}
