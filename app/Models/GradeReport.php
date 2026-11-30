<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GradeReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'scholarship_id',
        'start_month',
        'end_month',
        'year',
        'photo',
        'is_editable',
    ];

    protected $casts = [
        'start_month' => 'integer',
        'end_month' => 'integer',
        'year' => 'integer',
        'is_editable' => 'boolean',
    ];

    public function scholarship()
    {
        return $this->belongsTo(Scholarship::class);
    }

    public function notes()
    {
        return $this->hasMany(GradeNote::class);
    }

    public function periodType(): string
    {
        return match ($this->end_month - $this->start_month + 1) {
            1 => 'Mensual',
            2 => 'Bimestral',
            3 => 'Trimestral',
            4 => 'Cuatrimestral',
            5 => 'Quinquemestral',
            6 => 'Semestral',
            12 => 'Anual',
            default => 'Personalizado',
        };
    }

    public function periodLabel(): string
    {
        $start = ucfirst((string) now()->setDate($this->year, $this->start_month, 1)->locale('es')->monthName);
        $end = ucfirst((string) now()->setDate($this->year, $this->end_month, 1)->locale('es')->monthName);

        return $start === $end
            ? $start.' '.$this->year
            : $start.' – '.$end.' '.$this->year;
    }
}
