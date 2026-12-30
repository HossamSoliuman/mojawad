<?php

namespace App\Http\Requests;

use App\Models\VisitEvent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A batch of what happened in a visit, sent by resources/js/visit.js. No one
 * reads its errors, so it keeps the framework's messages.
 */
class StoreVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $milliseconds = ['nullable', 'integer', 'between:0,600000'];

        return [
            'visit' => ['required', 'uuid'],
            'visitor' => ['required', 'uuid'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'hour' => ['nullable', 'integer', 'between:0,23'],
            'touch' => ['boolean'],
            'referrer' => ['nullable', 'string', 'max:190'],
            'source' => ['nullable', 'string', 'max:80'],
            'campaign' => ['nullable', 'string', 'max:80'],

            'pages' => ['array', 'max:20'],
            'pages.*.key' => ['required', 'uuid'],
            'pages.*.path' => ['required', 'string', 'max:255', 'starts_with:/'],
            'pages.*.soft' => ['boolean'],
            'pages.*.seconds' => ['nullable', 'integer', 'between:0,86400'],
            'pages.*.ready_ms' => $milliseconds,
            'pages.*.ttfb_ms' => $milliseconds,
            'pages.*.fcp_ms' => $milliseconds,
            'pages.*.lcp_ms' => $milliseconds,
            'pages.*.inp_ms' => $milliseconds,
            'pages.*.cls' => ['nullable', 'numeric', 'between:0,100'],

            'listened' => ['array', 'max:20'],
            'listened.*.tilawa' => ['nullable', 'integer'],
            'listened.*.seconds' => ['required', 'integer', 'between:1,7200'],

            'events' => ['array', 'max:50'],
            'events.*.name' => ['required', Rule::in([
                VisitEvent::PLAY, VisitEvent::SEARCH, ...VisitEvent::ACTIONS, ...VisitEvent::PROBLEMS,
            ])],
            'events.*.tilawa' => ['nullable', 'integer'],
            'events.*.label' => ['nullable', 'string', 'max:190'],
            'events.*.path' => ['nullable', 'string', 'max:255'],
            'events.*.value' => $milliseconds,
        ];
    }
}
