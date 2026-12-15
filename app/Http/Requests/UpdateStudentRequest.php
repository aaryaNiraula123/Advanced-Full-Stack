<?php

namespace App\Http\Requests;

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('students', 'email')->ignore($this->route('student'))],
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:255',
            'date_of_birth' => 'required|date|before_or_equal:today',
            'course_id' => [
                'nullable',
                Rule::exists('courses', 'id')->where(function (Builder $query): void {
                    $user = $this->user();

                    if ($user !== null && ! $user->isAdmin()) {
                        $query->where('user_id', $user->id);
                    }
                }),
            ],
        ];
    }
}
