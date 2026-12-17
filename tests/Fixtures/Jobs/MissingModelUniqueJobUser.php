<?php

namespace MacropaySolutions\Kernel\Tests\Fixtures\Jobs;

use MacropaySolutions\Kernel\Database\Obvious\Model;

class MissingModelUniqueJobUser extends Model
{
    protected string $table = 'users';
}
