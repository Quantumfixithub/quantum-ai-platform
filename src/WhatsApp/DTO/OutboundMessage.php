<?php

declare(strict_types=1);

namespace QuantumAI\WhatsApp\DTO;

/**
 * Provider-agnostic representation of a message to be sent to a customer.
 * Use the static factories for the common cases; set fields individually
 * only for complex message types (templates, interactive).
 */
final class OutboundMessage
{
    /**
     * @param array<int, array<string, mixed>> $buttons   For interactive button messages.
     * @param array<int, array<string, mixed>> $sections  For interactive list messages.
     * @param array<string, mixed>             $template  Template name + language + components.
     */
    public function __construct(
        public readonly string $to,
        public readonly string $fromPhoneNumberId, // Meta's phone number ID, not the display number
        public readonly MessageType $type,
        public readonly ?string $text = null,
        public readonly ?string $mediaId = null,       // provider-uploaded media ID
        public readonly ?string $mediaUrl = null,      // alternative: public URL
        public readonly ?string $mediaCaption = null,
        public readonly ?string $mediaFileName = null,
        public readonly ?float $latitude = null,
        public readonly ?float $longitude = null,
        public readonly ?string $locationName = null,
        public readonly ?string $locationAddress = null,
        public readonly array $buttons = [],
        public readonly ?string $interactiveHeader = null,
        public readonly ?string $interactiveBody = null,
        public readonly ?string $interactiveFooter = null,
        public readonly ?string $listButtonText = null,
        public readonly array $sections = [],
        public readonly array $template = [],
        public readonly ?string $replyToMessageId = null, // quoted reply context
    ) {
    }

    public static function text(string $to, string $phoneNumberId, string $body): self
    {
        return new self(to: $to, fromPhoneNumberId: $phoneNumberId, type: MessageType::Text, text: $body);
    }

    public static function image(string $to, string $phoneNumberId, string $mediaId, ?string $caption = null): self
    {
        return new self(to: $to, fromPhoneNumberId: $phoneNumberId, type: MessageType::Image, mediaId: $mediaId, mediaCaption: $caption);
    }

    public static function document(string $to, string $phoneNumberId, string $mediaId, string $fileName, ?string $caption = null): self
    {
        return new self(to: $to, fromPhoneNumberId: $phoneNumberId, type: MessageType::Document, mediaId: $mediaId, mediaFileName: $fileName, mediaCaption: $caption);
    }

    /**
     * @param array<int, array{id: string, title: string}> $buttons Max 3 for WhatsApp.
     */
    public static function buttons(string $to, string $phoneNumberId, string $body, array $buttons, ?string $header = null, ?string $footer = null): self
    {
        return new self(
            to: $to,
            fromPhoneNumberId: $phoneNumberId,
            type: MessageType::Interactive,
            interactiveHeader: $header,
            interactiveBody: $body,
            interactiveFooter: $footer,
            buttons: $buttons,
        );
    }

    /**
     * @param array<int, array{title: string, rows: array<int, array{id: string, title: string, description?: string}>}> $sections
     */
    public static function list(string $to, string $phoneNumberId, string $body, string $buttonText, array $sections, ?string $header = null, ?string $footer = null): self
    {
        return new self(
            to: $to,
            fromPhoneNumberId: $phoneNumberId,
            type: MessageType::Interactive,
            interactiveHeader: $header,
            interactiveBody: $body,
            interactiveFooter: $footer,
            listButtonText: $buttonText,
            sections: $sections,
        );
    }

    /**
     * @param array<string, mixed> $templateConfig e.g. ['name'=>'hello_world','language'=>'en_US','components'=>[...]]
     */
    public static function template(string $to, string $phoneNumberId, array $templateConfig): self
    {
        return new self(to: $to, fromPhoneNumberId: $phoneNumberId, type: MessageType::Template, template: $templateConfig);
    }
}
