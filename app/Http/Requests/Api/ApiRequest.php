<?php

namespace App\Http\Requests\Api;

use App\Models\Run;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Request of the n8n API: the token is checked by the "n8n" middleware; a
 * validation error is attached to the run named in the request, if any.
 */
abstract class ApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Run named by n8n, ignored when it does not exist.
     */
    public function namedRun(): ?Run
    {
        $id = $this->input('run_id');

        return is_numeric($id) ? Run::query()->find((int) $id) : null;
    }

    protected function failedValidation(Validator $validator): void
    {
        $this->namedRun()?->recordError($this->path(), implode(' ', $validator->errors()->all()));

        parent::failedValidation($validator);
    }
}
