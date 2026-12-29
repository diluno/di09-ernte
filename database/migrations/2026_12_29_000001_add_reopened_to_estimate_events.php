<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE estimate_events MODIFY COLUMN kind ENUM('created','sent','accepted','declined','converted','pdf_generated','reopened') NOT NULL");
    }

    public function down(): void
    {
        DB::table('estimate_events')->where('kind', 'reopened')->delete();
        DB::statement("ALTER TABLE estimate_events MODIFY COLUMN kind ENUM('created','sent','accepted','declined','converted','pdf_generated') NOT NULL");
    }
};
