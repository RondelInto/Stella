<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Team decision OQ3 = C (2026-12-09): each location can have its own reorder level,
 * because the owner's file uses different levels at the commissary and the branches.
 *
 * NULL means "use the item's default" (inventory_items.reorder_level), so items that are
 * the same everywhere need only one number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_stocks', function (Blueprint $table) {
            $table->decimal('reorder_level', 12, 3)->nullable()->after('quantity_on_hand');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_stocks', function (Blueprint $table) {
            $table->dropColumn('reorder_level');
        });
    }
};
