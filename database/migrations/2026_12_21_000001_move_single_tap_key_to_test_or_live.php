<?php

use App\Services\AppSettings;
use Illuminate\Database\Migrations\Migration;

// Settings had one Tap key; it now has test and live keys. Move a saved key into its slot (see AppSettings).
return new class extends Migration
{
    public function up(): void
    {
        AppSettings::moveLegacyTapKey();
    }

    public function down(): void
    {
        // nothing to undo: the moved key stays in its test/live slot
    }
};
