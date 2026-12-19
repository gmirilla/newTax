<?php

namespace App\Http\Requests;

use App\Models\TenantFirsCredential;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFirsCredentialsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // NRS keys can sign invoices in the company's name: only the company admin may change them.
        return auth()->check() && auth()->user()->isAdmin();
    }

    public function rules(): array
    {
        // A first-time setup needs every key; later edits only send what changes.
        $required = TenantFirsCredential::where('tenant_id', $this->user()->tenant_id)->exists()
            ? 'nullable'
            : 'required';

        return [
            'service_id'       => [$required, 'string', 'max:200'],
            'api_key'          => [$required, 'string', 'max:500'],
            'secret_key'       => [$required, 'string', 'max:500'],
            'public_key'       => 'nullable|string|max:5000',
            'certificate'      => 'nullable|string|max:10000',
            'environment'      => ['required', Rule::in(TenantFirsCredential::ENVIRONMENTS)],
            'current_password' => 'required|current_password',
        ];
    }

    public function messages(): array
    {
        return [
            'service_id.required'       => 'Service ID is required.',
            'api_key.required'          => 'API Key is required.',
            'secret_key.required'       => 'Secret Key is required.',
            'current_password.required' => 'Enter your password to confirm this change.',
            'current_password.current_password' => 'That password is not correct.',
        ];
    }
}
