<?php

namespace App\Models;

use App\Models\Question;
use Illuminate\Database\Eloquent\Model;

class QuestionOption extends Model
{

    protected $fillable = [
        'question_id',
        'option_text',
        'option_image',
        'is_correct'
    ];

    public function question()
    {
        return $this->belongsTo(Question::class);
    }
}
