<?php

declare(strict_types=1);

namespace App;

use Carbon\CarbonImmutable;
use Database\Factories\WikiSuspensionNotificationRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $suspension_id
 * @property int $user_id
 * @property string $notification_type
 * @property string $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 *
 * @method static WikiSuspensionNotificationRecordFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiSuspensionNotificationRecord newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiSuspensionNotificationRecord newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiSuspensionNotificationRecord query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiSuspensionNotificationRecord whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiSuspensionNotificationRecord whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiSuspensionNotificationRecord whereNotificationType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiSuspensionNotificationRecord whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiSuspensionNotificationRecord whereSuspensionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiSuspensionNotificationRecord whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|WikiSuspensionNotificationRecord whereUserId($value)
 *
 * @mixin \Eloquent
 */
class WikiSuspensionNotificationRecord extends Model {
    /** @use HasFactory<WikiSuspensionNotificationRecordFactory> */
    use HasFactory;

    public function casts(): array {
        return [
            // cast to `CarbonImmutable` until we default to using `CarbonImmutable` globally in T430656
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
