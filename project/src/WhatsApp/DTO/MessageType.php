<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\DTO;

enum MessageType: string
{
    case Text = 'text';
    case Image = 'image';
    case Video = 'video';
    case Audio = 'audio';
    case Voice = 'voice';
    case Document = 'document';
    case Location = 'location';
    case Contacts = 'contacts';
    case Sticker = 'sticker';
    case Reaction = 'reaction';
    case Interactive = 'interactive';   // buttons, lists
    case Template = 'template';
    case Unknown = 'unknown';

    public function isMedia(): bool
    {
        return in_array($this, [self::Image, self::Video, self::Audio, self::Voice, self::Document, self::Sticker], true);
    }
}
