<?php

namespace App\Modules\Passport\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $code explore|connect|start
 * @property string $stamp_label
 * @property int $rule_version
 */
class MissionDefinition extends Model
{
    use HasUlids;

    public const CODES = ['explore', 'connect', 'start'];

    public $timestamps = false;

    protected $guarded = ['id'];
}
