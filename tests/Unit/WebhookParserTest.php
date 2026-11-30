<?php

declare(strict_types=1);

use Gowa\Sdk\Webhook\Dto\IncomingAck;
use Gowa\Sdk\Webhook\Dto\IncomingMessage;
use Gowa\Sdk\Webhook\Dto\IncomingReaction;
use Gowa\Sdk\Webhook\Event;
use Gowa\Sdk\Webhook\WebhookParser;

test('parses message event correctly', function () {
    $json = json_encode([
        'event'   => 'message',
        'payload' => [
            'id'         => 'WAMID_MSG_123',
            'chat_id'    => '5511999998888@s.whatsapp.net',
            'is_from_me' => false,
            'body'       => 'Olá! Gostaria de um orçamento.',
            'timestamp'  => '2026-08-29T10:00:00Z',
        ],
    ]);

    $parsed = WebhookParser::parse($json);

    expect($parsed['event'])->toBe(Event::Message);
    expect($parsed['event_id'])->toBe('message:WAMID_MSG_123');
    expect($parsed['data'])->toBeInstanceOf(IncomingMessage::class);

    /** @var IncomingMessage $msg */
    $msg = $parsed['data'];
    expect($msg->id)->toBe('WAMID_MSG_123');
    expect($msg->phone)->toBe('5511999998888');
    expect($msg->body)->toBe('Olá! Gostaria de um orçamento.');
    expect($msg->isEcho)->toBeFalse();
});

test('parses message.ack event correctly', function () {
    $payload = [
        'event'   => 'message.ack',
        'payload' => [
            'ids'          => ['WAMID_1', 'WAMID_2'],
            'receipt_type' => 'read',
            'chat_id'      => '5511999998888@s.whatsapp.net',
        ],
    ];

    $parsed = WebhookParser::parse($payload);

    expect($parsed['event'])->toBe(Event::MessageAck);
    expect($parsed['event_id'])->toBe('ack:WAMID_1,WAMID_2:read');
    expect($parsed['data'])->toBeInstanceOf(IncomingAck::class);

    /** @var IncomingAck $ack */
    $ack = $parsed['data'];
    expect($ack->isRead())->toBeTrue();
    expect($ack->messageIds)->toBe(['WAMID_1', 'WAMID_2']);
});

test('parses message.reaction event correctly', function () {
    $payload = [
        'event'   => 'message.reaction',
        'payload' => [
            'id'                 => 'REACT_1',
            'chat_id'            => '5511999998888@s.whatsapp.net',
            'reacted_message_id' => 'WAMID_TARGET',
            'reaction'           => '👍',
        ],
    ];

    $parsed = WebhookParser::parse($payload);

    expect($parsed['event'])->toBe(Event::MessageReaction);
    expect($parsed['data'])->toBeInstanceOf(IncomingReaction::class);

    /** @var IncomingReaction $reaction */
    $reaction = $parsed['data'];
    expect($reaction->emoji)->toBe('👍');
    expect($reaction->targetMessageId)->toBe('WAMID_TARGET');
});

test('parses live_location message event correctly', function () {
    $payload = [
        'event'     => 'message',
        'device_id' => '628123456789@s.whatsapp.net',
        'payload'   => [
            'id'            => '94D13237B4D7F33EE4A63228BBD79EC0',
            'chat_id'       => '5511999998888@s.whatsapp.net',
            'from'          => '5511999998888@s.whatsapp.net',
            'from_name'     => 'João',
            'timestamp'     => '2026-09-11T10:00:00Z',
            'live_location' => [
                'degreesLatitude'                   => -23.55052,
                'degreesLongitude'                  => -46.633308,
                'accuracyInMeters'                  => 15,
                'speedInMps'                        => 1.2,
                'degreesClockwiseFromMagneticNorth' => 180,
                'caption'                           => 'A caminho!',
                'sequenceNumber'                    => 1,
                'timeOffset'                        => 0,
            ],
        ],
    ];

    $parsed = WebhookParser::parse($payload);

    expect($parsed['event'])->toBe(Event::Message);
    expect($parsed['event_id'])->toBe('628123456789@s.whatsapp.net/message:94D13237B4D7F33EE4A63228BBD79EC0');
    expect($parsed['data'])->toBeInstanceOf(IncomingMessage::class);

    /** @var IncomingMessage $msg */
    $msg = $parsed['data'];
    expect($msg->id)->toBe('94D13237B4D7F33EE4A63228BBD79EC0');
    expect($msg->phone)->toBe('5511999998888');
    expect($msg->senderName)->toBe('João');
    expect($msg->type)->toBe('live_location');
    expect($msg->body)->toBe('A caminho!');
    expect($msg->isLocation())->toBeTrue();
    expect($msg->isLiveLocation())->toBeTrue();

    $liveLoc = $msg->liveLocation();
    expect($liveLoc)->not->toBeNull();
    expect($liveLoc->latitude)->toBe(-23.55052);
    expect($liveLoc->longitude)->toBe(-46.633308);
    expect($liveLoc->accuracyInMeters)->toBe(15);
    expect($liveLoc->speedInMps)->toBe(1.2);
    expect($liveLoc->degreesClockwiseFromMagneticNorth)->toBe(180);
    expect($liveLoc->caption)->toBe('A caminho!');
    expect($liveLoc->sequenceNumber)->toBe(1);
    expect($liveLoc->timeOffset)->toBe(0);

    $loc = $msg->location();
    expect($loc)->not->toBeNull();
    expect($loc->latitude)->toBe(-23.55052);
    expect($loc->longitude)->toBe(-46.633308);
});

test('parses static location message event correctly', function () {
    $payload = [
        'event'     => 'message',
        'device_id' => '628123456789@s.whatsapp.net',
        'payload'   => [
            'id'        => 'LOC_MSG_456',
            'chat_id'   => '5511999998888@s.whatsapp.net',
            'timestamp' => '2026-09-11T10:00:00Z',
            'location'  => [
                'degreesLatitude'  => -23.55052,
                'degreesLongitude' => -46.633308,
            ],
        ],
    ];

    $parsed = WebhookParser::parse($payload);
    /** @var IncomingMessage $msg */
    $msg = $parsed['data'];

    expect($msg->type)->toBe('location');
    expect($msg->isLocation())->toBeTrue();
    expect($msg->isLiveLocation())->toBeFalse();
    expect($msg->liveLocation())->toBeNull();
    expect($msg->location())->not->toBeNull();
    expect($msg->location()->latitude)->toBe(-23.55052);
    expect($msg->location()->longitude)->toBe(-46.633308);
});

test('parses poll message correctly', function () {
    $payload = [
        'event'     => 'message',
        'device_id' => '628123456789@s.whatsapp.net',
        'payload'   => [
            'id'      => 'POLL_MSG_1',
            'chat_id' => '5511999998888@s.whatsapp.net',
            'poll'    => [
                'type'     => 'creation',
                'poll_id'  => 'POLL_MSG_1',
                'question' => 'Qual o melhor dia?',
                'options'  => [
                    ['name' => 'Sexta'],
                    ['name' => 'Sábado'],
                ],
                'selectable_options_count' => 1,
            ],
        ],
    ];

    $parsed = WebhookParser::parse($payload);
    /** @var IncomingMessage $msg */
    $msg = $parsed['data'];

    expect($msg->type)->toBe('poll');
    expect($msg->isPoll())->toBeTrue();
    expect($msg->body)->toBe('Qual o melhor dia?');

    $poll = $msg->poll();
    expect($poll)->not->toBeNull();
    expect($poll->question)->toBe('Qual o melhor dia?');
    expect($poll->isCreation())->toBeTrue();
    expect($poll->options)->toHaveCount(2);
});

test('returns null when poll payload contains invalid fields', function () {
    $payload = [
        'event'     => 'message',
        'device_id' => '628123456789@s.whatsapp.net',
        'payload'   => [
            'id'      => 'POLL_MSG_INVALID',
            'chat_id' => '5511999998888@s.whatsapp.net',
            'poll'    => [
                'question' => 123,
            ],
        ],
    ];

    $parsed = WebhookParser::parse($payload);
    /** @var IncomingMessage $msg */
    $msg = $parsed['data'];

    expect($msg->type)->toBe('poll');
    expect($msg->isPoll())->toBeTrue();
    expect($msg->poll())->toBeNull();
});

test('parses event message correctly in 1:1 or group chat', function () {
    $payload = [
        'event'     => 'message',
        'device_id' => '628123456789@s.whatsapp.net',
        'payload'   => [
            'id'            => 'EVT_MSG_1',
            'chat_id'       => '5511999998888@s.whatsapp.net',
            'event_message' => [
                'name'        => 'Reunião 1:1 de Feedback',
                'description' => 'Alinhamento semanal',
                'start_time'  => 1757599200,
                'end_time'    => 1757602800,
                'call_link'   => 'https://call.whatsapp.com/video/abc',
            ],
        ],
    ];

    $parsed = WebhookParser::parse($payload);
    /** @var IncomingMessage $msg */
    $msg = $parsed['data'];

    expect($msg->type)->toBe('event');
    expect($msg->isEvent())->toBeTrue();
    expect($msg->body)->toBe('Reunião 1:1 de Feedback');

    $event = $msg->event();
    expect($event)->not->toBeNull();
    expect($event->name)->toBe('Reunião 1:1 de Feedback');
    expect($event->startTime)->toBe(1757599200);
    expect($event->callLink)->toBe('https://call.whatsapp.com/video/abc');
});

test('parses order message correctly', function () {
    $payload = [
        'event'     => 'message',
        'device_id' => '628123456789@s.whatsapp.net',
        'payload'   => [
            'id'      => 'ORDER_MSG_1',
            'chat_id' => '5511999998888@s.whatsapp.net',
            'order'   => [
                'order_id'            => 'ORD_1234',
                'order_title'         => 'Camisa Social',
                'item_count'          => 2,
                'total_amount_1000'   => 199900,
                'total_currency_code' => 'BRL',
            ],
        ],
    ];

    $parsed = WebhookParser::parse($payload);
    /** @var IncomingMessage $msg */
    $msg = $parsed['data'];

    expect($msg->type)->toBe('order');
    expect($msg->isOrder())->toBeTrue();
    expect($msg->body)->toBe('Camisa Social');

    $order = $msg->order();
    expect($order)->not->toBeNull();
    expect($order->orderId)->toBe('ORD_1234');
    expect($order->totalAmount)->toBe(199.9);
    expect($order->currency)->toBe('BRL');
});

test('parses contact and contacts_array messages correctly', function () {
    $singlePayload = [
        'event'     => 'message',
        'device_id' => '628123456789@s.whatsapp.net',
        'payload'   => [
            'id'      => 'CONTACT_MSG_1',
            'chat_id' => '5511999998888@s.whatsapp.net',
            'contact' => [
                'displayName'  => 'Ana Silva',
                'phone_number' => '+5511988881111',
            ],
        ],
    ];

    $parsedSingle = WebhookParser::parse($singlePayload);
    /** @var IncomingMessage $msgSingle */
    $msgSingle = $parsedSingle['data'];

    expect($msgSingle->type)->toBe('contact');
    expect($msgSingle->isContact())->toBeTrue();
    expect($msgSingle->contact())->not->toBeNull();
    expect($msgSingle->contact()->name)->toBe('Ana Silva');
    expect($msgSingle->contact()->phone())->toBe('+5511988881111');
    expect($msgSingle->contacts())->toHaveCount(1);

    $snakePayload = [
        'event'     => 'message',
        'device_id' => '628123456789@s.whatsapp.net',
        'payload'   => [
            'id'      => 'CONTACT_MSG_SNAKE',
            'chat_id' => '5511999998888@s.whatsapp.net',
            'contact' => [
                'display_name' => 'Marcos Dias',
                'phone_number' => '+5511988883333',
            ],
        ],
    ];
    $parsedSnake = WebhookParser::parse($snakePayload);
    /** @var IncomingMessage $msgSnake */
    $msgSnake = $parsedSnake['data'];
    expect($msgSnake->type)->toBe('contact');
    expect($msgSnake->contact())->not->toBeNull();
    expect($msgSnake->contact()->name)->toBe('Marcos Dias');
    expect($msgSnake->contacts())->toHaveCount(1);

    $arrayPayload = [
        'event'     => 'message',
        'device_id' => '628123456789@s.whatsapp.net',
        'payload'   => [
            'id'             => 'CONTACTS_MSG_2',
            'chat_id'        => '5511999998888@s.whatsapp.net',
            'contacts_array' => [
                ['displayName' => 'Contato 1', 'phone_number' => '+5511988881111'],
                ['displayName' => 'Contato 2', 'phone_number' => '+5511988882222'],
            ],
        ],
    ];

    $parsedArray = WebhookParser::parse($arrayPayload);
    /** @var IncomingMessage $msgArray */
    $msgArray = $parsedArray['data'];

    expect($msgArray->type)->toBe('contacts_array');
    expect($msgArray->isContact())->toBeTrue();
    expect($msgArray->contacts())->toHaveCount(2);
    expect($msgArray->contact()->name)->toBe('Contato 1');
});

test('parses video_note message correctly', function () {
    $payload = [
        'event'     => 'message',
        'device_id' => '628123456789@s.whatsapp.net',
        'payload'   => [
            'id'         => 'PTV_MSG_1',
            'chat_id'    => '5511999998888@s.whatsapp.net',
            'video_note' => [
                'url' => 'https://mmg.whatsapp.net/v/ptv.mp4',
            ],
        ],
    ];

    $parsed = WebhookParser::parse($payload);
    /** @var IncomingMessage $msg */
    $msg = $parsed['data'];

    expect($msg->type)->toBe('video_note');
    expect($msg->isVideoNote())->toBeTrue();
    expect($msg->isMedia())->toBeTrue();
});

test('parses label and newsletter events correctly', function () {
    expect(Event::tryFromValue('label.edit'))->toBe(Event::LabelEdit);
    expect(Event::tryFromValue('label.association'))->toBe(Event::LabelAssociation);
    expect(Event::tryFromValue('newsletter.joined'))->toBe(Event::NewsletterJoined);
    expect(Event::tryFromValue('newsletter.left'))->toBe(Event::NewsletterLeft);
    expect(Event::tryFromValue('newsletter.message'))->toBe(Event::NewsletterMessage);
    expect(Event::tryFromValue('newsletter.mute'))->toBe(Event::NewsletterMute);
});

test('echo message without chat_id returns null from fromPayload', function () {
    $payload = [
        'event'   => 'message',
        'payload' => [
            'id'         => 'ECHO_MSG_WITHOUT_CHAT_ID',
            'from'       => '5511888888888@s.whatsapp.net', // store owner phone
            'is_from_me' => true,
            'body'       => 'Message sent from store phone',
        ],
    ];

    $parsed = WebhookParser::parse($payload);
    expect($parsed['data'])->toBeNull();

    $dto = IncomingMessage::fromPayload($payload);
    expect($dto)->toBeNull();
});

test('echo message with chat_id sets phone to contact and not from phone', function () {
    $payload = [
        'event'   => 'message',
        'payload' => [
            'id'         => 'ECHO_MSG_WITH_CHAT_ID',
            'from'       => '5511888888888@s.whatsapp.net', // store owner phone
            'chat_id'    => '5511999991234@s.whatsapp.net', // client/contact phone
            'is_from_me' => true,
            'body'       => 'Hello client!',
        ],
    ];

    $parsed = WebhookParser::parse($payload);
    expect($parsed['data'])->toBeInstanceOf(IncomingMessage::class);

    /** @var IncomingMessage $msg */
    $msg = $parsed['data'];
    expect($msg->isEcho)->toBeTrue();
    expect($msg->chatId)->toBe('5511999991234@s.whatsapp.net');
    expect($msg->phone)->toBe('5511999991234');
    expect($msg->phone)->not->toBe('5511888888888');
});

test('parses message with referral metadata from json string or array', function () {
    $payloadJsonString = [
        'event'   => 'message',
        'payload' => [
            'id'                => 'AD_MSG_1',
            'chat_id'           => '5511999991234@s.whatsapp.net',
            'body'              => 'Vi o anúncio no Instagram',
            'referral_metadata' => '{"ctwa_clid":"ad_click_123","source_app":"instagram","headline":"Promoção de Verão"}',
        ],
    ];

    $parsed1 = WebhookParser::parse($payloadJsonString);
    /** @var IncomingMessage $msg1 */
    $msg1 = $parsed1['data'];

    expect($msg1->isReferral())->toBeTrue()
        ->and($msg1->referral())->toBeArray()
        ->and($msg1->referral()['ctwa_clid'])->toBe('ad_click_123')
        ->and($msg1->referral()['source_app'])->toBe('instagram')
        ->and($msg1->referral()['headline'])->toBe('Promoção de Verão');

    $payloadArray = [
        'event'   => 'message',
        'payload' => [
            'id'                => 'AD_MSG_2',
            'chat_id'           => '5511999991234@s.whatsapp.net',
            'body'              => 'Quero saber mais',
            'referral_metadata' => [
                'ctwa_clid'  => 'ad_click_456',
                'source_app' => 'facebook',
            ],
        ],
    ];

    $parsed2 = WebhookParser::parse($payloadArray);
    /** @var IncomingMessage $msg2 */
    $msg2 = $parsed2['data'];

    expect($msg2->isReferral())->toBeTrue()
        ->and($msg2->referral()['ctwa_clid'])->toBe('ad_click_456')
        ->and($msg2->referral()['source_app'])->toBe('facebook');

    $payloadNoReferral = [
        'event'   => 'message',
        'payload' => [
            'id'      => 'PLAIN_MSG',
            'chat_id' => '5511999991234@s.whatsapp.net',
            'body'    => 'Oi normal',
        ],
    ];

    $parsed3 = WebhookParser::parse($payloadNoReferral);
    /** @var IncomingMessage $msg3 */
    $msg3 = $parsed3['data'];

    expect($msg3->isReferral())->toBeFalse()
        ->and($msg3->referral())->toBeNull();

    $payloadEmptyMetadataFallback = [
        'event'   => 'message',
        'payload' => [
            'id'                => 'FALLBACK_MSG',
            'chat_id'           => '5511999991234@s.whatsapp.net',
            'body'              => 'Fallback test',
            'referral_metadata' => '',
            'referral'          => [
                'ctwa_clid' => 'fallback_ctwa_789',
            ],
        ],
    ];

    $parsed4 = WebhookParser::parse($payloadEmptyMetadataFallback);
    /** @var IncomingMessage $msg4 */
    $msg4 = $parsed4['data'];

    expect($msg4->isReferral())->toBeTrue()
        ->and($msg4->referral())->toBe(['ctwa_clid' => 'fallback_ctwa_789']);

    $payloadListFallback = [
        'event'   => 'message',
        'payload' => [
            'id'                => 'LIST_FALLBACK_MSG',
            'chat_id'           => '5511999991234@s.whatsapp.net',
            'body'              => 'List fallback test',
            'referral_metadata' => ['invalido_item_1', 'invalido_item_2'],
            'referral'          => [
                'ctwa_clid' => 'valid_assoc_123',
            ],
        ],
    ];

    $parsed5 = WebhookParser::parse($payloadListFallback);
    /** @var IncomingMessage $msg5 */
    $msg5 = $parsed5['data'];

    expect($msg5->isReferral())->toBeTrue()
        ->and($msg5->referral())->toBe(['ctwa_clid' => 'valid_assoc_123']);

    $payloadJsonListFallback = [
        'event'   => 'message',
        'payload' => [
            'id'                => 'JSON_LIST_FALLBACK_MSG',
            'chat_id'           => '5511999991234@s.whatsapp.net',
            'body'              => 'JSON list fallback test',
            'referral_metadata' => '["invalido", 123]',
            'referral'          => [
                'ctwa_clid' => 'valid_json_assoc_456',
            ],
        ],
    ];

    $parsed6 = WebhookParser::parse($payloadJsonListFallback);
    /** @var IncomingMessage $msg6 */
    $msg6 = $parsed6['data'];

    expect($msg6->isReferral())->toBeTrue()
        ->and($msg6->referral())->toBe(['ctwa_clid' => 'valid_json_assoc_456']);
});

test('event ids are scoped to the emitting slot so two devices in one group do not collide', function () {
    $event = fn(string $session) => [
        'event'      => 'message',
        'device_id'  => '628111@s.whatsapp.net',
        'session_id' => $session,
        'payload'    => ['id' => 'GROUP_MSG', 'chat_id' => '120363@g.us', 'body' => 'oi'],
    ];

    $a = WebhookParser::parse($event('sales'));
    $b = WebhookParser::parse($event('support'));

    expect($a->eventId)->toBe('sales/message:GROUP_MSG')
        ->and($b->eventId)->toBe('support/message:GROUP_MSG')
        ->and($a->sessionId)->toBe('sales')
        ->and($a->deviceId)->toBe('628111@s.whatsapp.net');
});

test('group read receipts from different participants get distinct event ids', function () {
    $receipt = fn(string $from) => [
        'event'   => 'message.ack',
        'payload' => ['ids' => ['M1'], 'receipt_type' => 'read', 'chat_id' => '120363@g.us', 'from' => $from],
    ];

    expect(WebhookParser::parse($receipt('5511@s.whatsapp.net'))->eventId)->toBe('ack:M1:read:5511@s.whatsapp.net')
        ->and(WebhookParser::parse($receipt('5522@s.whatsapp.net'))->eventId)->toBe('ack:M1:read:5522@s.whatsapp.net')
        ->and(WebhookParser::parse($receipt('5511@s.whatsapp.net'))->ack()?->from)->toBe('5511@s.whatsapp.net');
});

test('played receipts are recognised', function (string $type) {
    $ack = WebhookParser::parse([
        'event'   => 'message.ack',
        'payload' => ['ids' => ['M1'], 'receipt_type' => $type],
    ])->ack();

    expect($ack?->isPlayed())->toBeTrue()
        ->and($ack?->isRead())->toBeFalse();
})->with(['played', 'played-self']);

test('message.deleted uses deleted_message_id for its event id', function () {
    $parsed = WebhookParser::parse([
        'event'   => 'message.deleted',
        'payload' => ['deleted_message_id' => '3EB0C127', 'chat_id' => '5511@s.whatsapp.net'],
    ]);

    expect($parsed->eventId)->toBe('message.deleted:3EB0C127');
});

test('events added in GOWA 9.6 to 9.11 are recognised', function (string $name, Event $event, bool $device) {
    $parsed = WebhookParser::parse(['event' => $name, 'session_id' => 'sales', 'payload' => []]);

    expect($parsed->event)->toBe($event)
        ->and($parsed->isDeviceEvent())->toBe($device);
})->with([
    ['presence', Event::Presence, false],
    ['group.info', Event::GroupInfo, false],
    ['device.logged_out', Event::DeviceLoggedOut, true],
    ['device.temporary_ban', Event::DeviceTemporaryBan, true],
    ['device.reachout_timelock', Event::DeviceReachoutTimelock, true],
]);

test('auto-downloaded media without caption arrives as a path string', function () {
    $msg = WebhookParser::parse([
        'event'   => 'message',
        'payload' => [
            'id'         => 'IMG_1',
            'chat_id'    => '5511999998888@s.whatsapp.net',
            'image'      => 'statics/media/1752404751-ad9e37ac.jpe',
            'media_info' => ['mime_type' => 'image/jpeg', 'file_length' => 204800],
        ],
    ])->message();

    expect($msg?->type)->toBe('image')
        ->and($msg?->mediaPath())->toBe('statics/media/1752404751-ad9e37ac.jpe')
        ->and($msg?->mediaUrl())->toBeNull()
        ->and($msg?->mediaMimeType())->toBe('image/jpeg')
        ->and($msg?->mediaPayload())->toBe([
            'path'        => 'statics/media/1752404751-ad9e37ac.jpe',
            'mime_type'   => 'image/jpeg',
            'file_length' => 204800,
        ]);
});

test('auto-downloaded media with caption arrives as path and caption', function () {
    $msg = WebhookParser::parse([
        'event'   => 'message',
        'payload' => [
            'id'      => 'VID_1',
            'chat_id' => '5511999998888@s.whatsapp.net',
            'video'   => ['path' => 'statics/media/v.mp4', 'caption' => 'olha'],
        ],
    ])->message();

    expect($msg?->mediaPath())->toBe('statics/media/v.mp4')
        ->and($msg?->mediaPayload()['caption'])->toBe('olha');
});

test('voice notes are detected from media_info.ptt', function () {
    $voice = WebhookParser::parse([
        'event'   => 'message',
        'payload' => [
            'id'         => 'PTT_1',
            'chat_id'    => '5511999998888@s.whatsapp.net',
            'audio'      => ['url' => 'https://mmg.whatsapp.net/v/a.enc'],
            'media_info' => ['mime_type' => 'audio/ogg; codecs=opus', 'ptt' => true, 'seconds' => 7],
        ],
    ])->message();

    expect($voice?->isVoiceNote())->toBeTrue()
        ->and($voice?->mediaUrl())->toBe('https://mmg.whatsapp.net/v/a.enc')
        ->and($voice?->mediaMimeType())->toBe('audio/ogg; codecs=opus');
});

test('media helpers stay empty for non-media messages', function () {
    $msg = WebhookParser::parse([
        'event'   => 'message',
        'payload' => ['id' => 'T1', 'chat_id' => '5511@s.whatsapp.net', 'body' => 'oi'],
    ])->message();

    expect($msg?->mediaPayload())->toBe([])
        ->and($msg?->mediaPath())->toBeNull()
        ->and($msg?->isVoiceNote())->toBeFalse();
});

test('senderPhone reads the participant, not the group', function () {
    $msg = WebhookParser::parse([
        'event'   => 'message',
        'payload' => [
            'id'       => 'G1',
            'chat_id'  => '120363402106@g.us',
            'from'     => '5511999998888:12@s.whatsapp.net',
            'from_lid' => '251556368777322@lid',
            'body'     => 'oi',
        ],
    ])->message();

    expect($msg?->phone)->toBe('120363402106')
        ->and($msg?->senderPhone())->toBe('5511999998888')
        ->and($msg?->fromLid)->toBe('251556368777322@lid');
});

test('senderPhone is null when the sender is known only by LID', function () {
    $msg = WebhookParser::parse([
        'event'   => 'message',
        'payload' => ['id' => 'L1', 'chat_id' => '251556368777322@lid', 'from' => '251556368777322@lid', 'body' => 'oi'],
    ])->message();

    expect($msg?->senderPhone())->toBeNull();
});

test('senderPhone falls back to a direct chat when from is missing', function () {
    $msg = WebhookParser::parse([
        'event'   => 'message',
        'payload' => ['id' => 'D1', 'chat_id' => '5511999998888@s.whatsapp.net', 'body' => 'oi'],
    ])->message();

    expect($msg?->senderPhone())->toBe('5511999998888');
});

test('senderPhone is null for an own message without from', function () {
    $msg = WebhookParser::parse([
        'event'   => 'message',
        'payload' => ['id' => 'E1', 'chat_id' => '5511999998888@s.whatsapp.net', 'is_from_me' => true, 'body' => 'oi'],
    ])->message();

    expect($msg?->isEcho)->toBeTrue()
        ->and($msg?->senderPhone())->toBeNull();
});
