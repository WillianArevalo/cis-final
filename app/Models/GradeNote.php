<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GradeNote extends Model
{
    use HasFactory;

    protected $fillable = [
        'scholarship_id',
        'subject',
        'grade',
        'photo',
    ];

    protected $casts = [
        'grade' => 'decimal:2',
    ];

    public function scholarship()
    {
        return $this->belongsTo(Scholarship::class);
    }
}
