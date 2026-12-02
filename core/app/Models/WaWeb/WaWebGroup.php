<?php

namespace App\Models\WaWeb;

use Illuminate\Database\Eloquent\Model;

class WaWebGroup extends Model
{
    protected $table   = 'wa-web-groups';
    protected $guarded = ['id'];

    public function customers()
    {
        return $this->belongsToMany(WaWebCustomer::class, 'wa-web-customer-group', 'wa_web_group_id', 'wa_web_customer_id');
    }
}
