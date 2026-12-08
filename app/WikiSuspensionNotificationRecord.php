<?php

namespace App;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WikiSuspensionNotificationRecord extends Model {
    /** @use HasFactory<\Database\Factories\WikiSuspensionNotificationRecordFactory> */
    use HasFactory;

    public function markSent(): void {
        $this->attributes['status'] = 'sent';
        $this->save();
    }

}
