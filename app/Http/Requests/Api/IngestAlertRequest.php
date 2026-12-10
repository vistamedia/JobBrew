<?php

namespace App\Http\Requests\Api;

/**
 * POST /api/alerts/ingest: one alert e-mail of the Gmail label "Offres", as read by n8n.
 *
 *     {"run_id": 12, "message_id": "<Gmail id>", "sender": "...", "subject": "...",
 *      "received_at": "2026-12-10T08:59:37+01:00", "headers": {...}, "html": "...", "text": "..."}
 */
final class IngestAlertRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'run_id' => ['nullable', 'integer'],
            'message_id' => ['required', 'string', 'max:255'],
            'sender' => ['required', 'string', 'max:2000'],
            'subject' => ['nullable', 'string', 'max:5000'],
            'received_at' => ['nullable', 'date'],
            'headers' => ['nullable', 'array'],
            'html' => ['nullable', 'string', 'required_without:text'],
            'text' => ['nullable', 'string', 'required_without:html'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'html.required_without' => 'L\'e-mail doit avoir un corps HTML ou texte.',
            'text.required_without' => 'L\'e-mail doit avoir un corps HTML ou texte.',
        ];
    }
}
