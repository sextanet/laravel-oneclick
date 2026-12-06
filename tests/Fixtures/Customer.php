<?php

namespace SextaNet\LaravelOneclick\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use SextaNet\LaravelOneclick\Traits\HasOneclick;

class Customer extends Model
{
    use HasOneclick;

    protected $guarded = [];
}
