<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void {
        Schema::table('wiki_suspension_notification_records', function (Blueprint $table) {
            $table->enum('notification_type', ['suspension_upcoming', 'now_suspended'])
                ->change();
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        throw new RuntimeException('Reversing migrations is not supported');
    }
};
