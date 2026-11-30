<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GradeNote extends Model
{
    use HasFactory;

    protected $fillable = [
        'grade_report_id',
        'subject',
        'grade',
    ];

    protected $casts = [
        'grade' => 'decimal:2',
    ];

    public function report()
    {
        return $this->belongsTo(GradeReport::class, 'grade_report_id');
    }
}
