<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreBookingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'duration' => ['required', 'integer', 'min:1', 'max:365'],
            'started_at' => ['required', 'date', 'after:today'],
            'store_id' => ['required', 'integer', 'exists:stores,id,is_open,1,deleted_at,NULL'], 'delivery_method' => ['required', 'in:pickup,delivery'],
            'address' => ['required_if:delivery_method,delivery', 'nullable', 'string', 'max:500'],
        ];
    }
}
