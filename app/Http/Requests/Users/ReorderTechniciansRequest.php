<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class ReorderTechniciansRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reorderTechnicians', User::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'user_ids' => ['required', 'array'],
            'user_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $submitted = collect($this->input('user_ids', []))
                ->map(static fn (mixed $id): int => (int) $id)
                ->sort()
                ->values();
            $technicians = User::query()
                ->forCurrentDealer()
                ->where('status', 'active')
                ->where('type', 'technician')
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->sort()
                ->values();

            if ($submitted->all() !== $technicians->all()) {
                $validator->errors()->add('user_ids', 'The technician list changed. Refresh the page and try again.');
            }
        });
    }
}
