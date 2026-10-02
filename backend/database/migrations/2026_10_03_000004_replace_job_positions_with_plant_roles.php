<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The company's own job positions, in the order they are listed.
     * title => [code, level, description, title it replaces (null: a new position)].
     *
     * Existing positions are renamed, never deleted: employees.job_position_id
     * cascades on delete, so removing a position would remove its employees.
     */
    public const POSITIONS = [
        'General Manager' => ['GM-001', 'Senior', 'Leads the company and is accountable for its results', 'Product Manager'],
        'Operations Manager' => ['OM-001', 'Senior', 'Runs day-to-day plant operations', 'Engineering Manager'],
        'Production Supervisor' => ['PS-001', 'Senior', 'Supervises a production shift and its operators', 'Senior Software Engineer'],
        'Production Operator' => ['POP-001', 'Junior', 'Operates production equipment on the line', 'Software Engineer'],
        'Chemical Mixer' => ['CM-001', 'Mid', 'Prepares and blends chemical batches to formula', 'DevOps Engineer'],
        'Quality Control Analyst' => ['QCA-001', 'Mid', 'Tests batches and checks them against specification', 'QA Engineer'],
        'Laboratory Technician' => ['LT-001', 'Mid', 'Runs laboratory tests and keeps the instruments calibrated', 'UX Designer'],
        'Safety Officer' => ['SO-001', 'Senior', 'Keeps the plant compliant with safety rules and procedures', 'Legal Counsel'],
        'Maintenance Technician' => ['MT-001', 'Mid', 'Maintains and repairs plant equipment', 'IT Support Specialist'],
        'Warehouseman' => ['WH-001', 'Junior', 'Receives, stores and releases materials and finished goods', null],
        'Inventory Controller' => ['IC-001', 'Mid', 'Keeps stock records accurate and reconciled', 'Operations Coordinator'],
        'Purchasing Officer' => ['PUO-001', 'Mid', 'Buys raw materials and supplies', 'Marketing Specialist'],
        'Sales Representative' => ['SR-001', 'Mid', 'Drives sales and client relationships', 'Sales Representative'],
        'Accounting Staff' => ['AS-001', 'Mid', 'Keeps the books and prepares financial records', 'Financial Analyst'],
        'HR Staff' => ['HRS-001', 'Mid', 'Handles HR processes and employee relations', 'HR Specialist'],
        'Administrative Assistant' => ['AA-001', 'Junior', 'Supports the office with records, scheduling and correspondence', 'Customer Success Manager'],
        'Delivery Driver' => ['DD-001', 'Junior', 'Delivers finished goods to customers', null],
        'Utility Worker' => ['UW-001', 'Junior', 'Keeps the plant and its grounds clean and in order', null],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('job_positions', 'sort_order')) {
            Schema::table('job_positions', function (Blueprint $table) {
                // Where the position stands in the list; the lists used to come back in no set order.
                $table->unsignedSmallInteger('sort_order')->default(0);
            });
        }

        // A new, empty database gets the positions from JobPositionsSeeder instead.
        if (! DB::table('job_positions')->exists()) {
            return;
        }

        $order = 0;
        foreach (self::POSITIONS as $title => [$code, $level, $description, $replaces]) {
            $values = ['title' => $title, 'code' => $code, 'level' => $level, 'description' => $description, 'sort_order' => ++$order, 'updated_at' => now()];
            $existing = DB::table('job_positions')->whereIn('title', array_filter([$replaces, $title]))->orderBy('id')->value('id');

            if ($existing) {
                DB::table('job_positions')->where('id', $existing)->update($values);
            } else {
                // No position to rename: add it. It belongs to Operations where that department exists.
                DB::table('job_positions')->insert([
                    ...$values,
                    'department_id' => DB::table('departments')->where('name', 'Operations')->value('id'),
                    'is_active' => true,
                    'created_at' => now(),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The titles stay: there is no telling which were renamed here and which by hand since.
        Schema::table('job_positions', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};
