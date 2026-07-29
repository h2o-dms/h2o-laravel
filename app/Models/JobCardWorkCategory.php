<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class JobCardWorkCategory extends LegacyModel
{
    protected $table = 'job_card_work_categories';

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class, 'job_card_work_category_id', 'id');
    }
}
