<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['batch_id', 'original_contact_id', 'contact_name', 'city', 'phone', 'normalized_phone'])]
class ContactCopyItem extends Model
{
    public $timestamps = false;
}
