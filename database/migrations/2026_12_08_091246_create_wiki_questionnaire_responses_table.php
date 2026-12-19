<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void {
        Schema::create('wiki_questionnaire_responses', function (Blueprint $table) {
            $table->id();

            // Can't use the `foreignId()` method because the `wikis.id` column isn't an unsigned big integer
            $table->unsignedInteger('wiki_id');
            $table->foreign('wiki_id')
                ->references('id')
                ->on('wikis')
                ->restrictOnUpdate()
                ->restrictOnDelete();

            // Can't use the `foreignId()` method because the `users.id` column isn't an unsigned big integer
            $table->unsignedInteger('user_id')->nullable(); // nullable for importing survey data
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->restrictOnUpdate()
                ->restrictOnDelete();

            $table->enum('reuse_intention', ['intended', 'not_ready', 'not_intended', 'not_sure'])->nullable();
            $table->text('purpose')->nullable();
            $table->text('dataset_description')->nullable();
            $table->text('audience')->nullable();
            $table->text('contributors')->nullable();
            $table->text('knowledge_equity')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void {
        Schema::dropIfExists('wiki_questionnaire_responses');
    }
};
