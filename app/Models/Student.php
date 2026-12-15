<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Student extends Model
{
    protected $fillable = ['name', 'email', 'phone', 'address', 'date_of_birth', 'course_id', 'user_id'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date'];
    }

    protected function age(): Attribute
    {
        return Attribute::get(
            fn () => $this->date_of_birth?->age
        );
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
