<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Site extends LegacyModel
{
    protected $table = 'sites';

    public function contents(): HasMany
    {
        return $this->hasMany(Content::class, 'site_id', 'id');
    }

    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class, 'site_id', 'id');
    }

    public function metaData(): HasMany
    {
        return $this->hasMany(MetaData::class, 'site_id', 'id');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(Page::class, 'site_id', 'id');
    }

    public function siteAliases(): HasMany
    {
        return $this->hasMany(SiteAlias::class, 'site_id', 'id');
    }

    public function systemEmailTemplates(): HasMany
    {
        return $this->hasMany(SystemEmailTemplate::class, 'site_id', 'id');
    }
}
