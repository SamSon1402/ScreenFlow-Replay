<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Workflow;
use Illuminate\Foundation\Http\FormRequest;

final class ApplyRefinementRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Workflow $workflow */
        $workflow = $this->route('workflow');

        // Only the owner can refine. Team-share rules go here later.
        return $this->user() !== null
            && $workflow->user_id === $this->user()->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'instruction' => [
                'required',
                'string',
                'min:3',
                'max:1000',
            ],
            // Optional: scope the refinement to specific steps. If omitted,
            // the LLM infers scope from the instruction text.
            'step_ids'    => ['sometimes', 'array', 'max:50'],
            'step_ids.*'  => ['ulid', 'exists:steps,id'],
        ];
    }
}
