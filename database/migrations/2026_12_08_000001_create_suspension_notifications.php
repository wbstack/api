<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void {
        Schema::create('wiki_suspension_notification_records', function (Blueprint $table) {
            $table->id();

            $table->foreignId('suspension_id')
                ->constrained('wiki_suspensions')
                ->restrictOnUpdate()
                ->restrictOnDelete();

            // TODO: `user_id` or `wiki_manager_id`
            // Can't use the `foreignId()` method because the `users.id` column isn't an unsigned big integer
            $table->integer('user_id')->unsigned();
            $table->foreign('user_id')->references('id')->on('users')
                ->restrictOnUpdate()
                ->restrictOnDelete();

            // TODO: create the other enums now, or do it in separate migrations with each new notification?
            $table->enum('notification_type', ['suspension_upcoming']);

            $table->enum('status', ['queued']);

            $table->timestamps();

            $table->unique(['suspension_id', 'user_id'], 'suspension_notification_records_suspension_id_user_id_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        throw new RuntimeException('Reversing migrations is not supported');
    }
};
