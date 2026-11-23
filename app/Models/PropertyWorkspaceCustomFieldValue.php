<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PropertyWorkspaceCustomFieldValue extends Model
{
    protected $table = 'property_workspace_custom_field_values';

    protected $fillable = [
        'agent_user_id',
        'module',
        'record_type',
        'record_id',
        'field_key',
        'field_label',
        'field_type',
        'field_value',
    ];
}
