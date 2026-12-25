<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Address extends Model
{
 protected $fillable = ['user_id','name','phone','address','city','is_default'];

 protected function casts(): array { return ['is_default'=>'boolean']; }
 
}
