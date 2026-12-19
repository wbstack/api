<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void {
        Schema::create('wiki_questionnaire_consents', function (Blueprint $table) {
            $table->id();

            // Can't use the `foreignId()` method because the `wikis.id` column isn't an unsigned big integer
            $table->unsignedInteger('wiki_id');
            $table->foreign('wiki_id')
                ->references('id')
                ->on('wikis')
                ->restrictOnUpdate()
                ->restrictOnDelete();

            // Can't use the `foreignId()` method because the `users.id` column isn't an unsigned big integer
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->restrictOnUpdate()
                ->restrictOnDelete();

            $table->dateTime('consented_at');
            $table->timestamps();

            $table->unique('wiki_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::dropIfExists('wiki_questionnaire_consents');
    }
};
