<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Alter the embedding column to use 384 dimensions instead of 1536
        DB::statement('ALTER TABLE vacancies ALTER COLUMN embedding TYPE vector(384)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert back to 1536 dimensions
        DB::statement('ALTER TABLE vacancies ALTER COLUMN embedding TYPE vector(1536)');
    }
};
