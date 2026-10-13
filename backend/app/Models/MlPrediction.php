<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MlPrediction extends Model
{
    protected $fillable = [
        'employee_id',
        'model',
        'model_version',
        'predicted_label',
        'probabilities',
        'top_features',
        'followed',
    ];

    protected $casts = [
        'probabilities' => 'array',
        'top_features' => 'array',
        'followed' => 'boolean',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
