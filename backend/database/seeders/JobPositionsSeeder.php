<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class JobPositionsSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Listed by id, which the other seeders refer to; sort_order is where each one stands in the
        // company's own list (General Manager first). Ids 1 to 15 are the positions that were renamed
        // from the original software-company set, so seeded employees keep the same position ids.
        $positions = [
            ['department_id' => 1, 'title' => 'Production Operator', 'code' => 'POP-001', 'description' => 'Operates production equipment on the line', 'level' => 'Junior', 'sort_order' => 4],
            ['department_id' => 1, 'title' => 'Production Supervisor', 'code' => 'PS-001', 'description' => 'Supervises a production shift and its operators', 'level' => 'Senior', 'sort_order' => 3],
            ['department_id' => 2, 'title' => 'HR Staff', 'code' => 'HRS-001', 'description' => 'Handles HR processes and employee relations', 'level' => 'Mid', 'sort_order' => 15],
            ['department_id' => 3, 'title' => 'Sales Representative', 'code' => 'SR-001', 'description' => 'Drives sales and client relationships', 'level' => 'Mid', 'sort_order' => 13],
            ['department_id' => 1, 'title' => 'Operations Manager', 'code' => 'OM-001', 'description' => 'Runs day-to-day plant operations', 'level' => 'Senior', 'sort_order' => 2],
            ['department_id' => 4, 'title' => 'Purchasing Officer', 'code' => 'PUO-001', 'description' => 'Buys raw materials and supplies', 'level' => 'Mid', 'sort_order' => 12],
            ['department_id' => 5, 'title' => 'Accounting Staff', 'code' => 'AS-001', 'description' => 'Keeps the books and prepares financial records', 'level' => 'Mid', 'sort_order' => 14],
            ['department_id' => 6, 'title' => 'Inventory Controller', 'code' => 'IC-001', 'description' => 'Keeps stock records accurate and reconciled', 'level' => 'Mid', 'sort_order' => 11],
            ['department_id' => 7, 'title' => 'Maintenance Technician', 'code' => 'MT-001', 'description' => 'Maintains and repairs plant equipment', 'level' => 'Mid', 'sort_order' => 9],
            ['department_id' => 8, 'title' => 'Administrative Assistant', 'code' => 'AA-001', 'description' => 'Supports the office with records, scheduling and correspondence', 'level' => 'Junior', 'sort_order' => 16],
            ['department_id' => 9, 'title' => 'General Manager', 'code' => 'GM-001', 'description' => 'Leads the company and is accountable for its results', 'level' => 'Senior', 'sort_order' => 1],
            ['department_id' => 10, 'title' => 'Safety Officer', 'code' => 'SO-001', 'description' => 'Keeps the plant compliant with safety rules and procedures', 'level' => 'Senior', 'sort_order' => 8],
            ['department_id' => 11, 'title' => 'Laboratory Technician', 'code' => 'LT-001', 'description' => 'Runs laboratory tests and keeps the instruments calibrated', 'level' => 'Mid', 'sort_order' => 7],
            ['department_id' => 12, 'title' => 'Quality Control Analyst', 'code' => 'QCA-001', 'description' => 'Tests batches and checks them against specification', 'level' => 'Mid', 'sort_order' => 6],
            ['department_id' => 1, 'title' => 'Chemical Mixer', 'code' => 'CM-001', 'description' => 'Prepares and blends chemical batches to formula', 'level' => 'Mid', 'sort_order' => 5],
            ['department_id' => 6, 'title' => 'Warehouseman', 'code' => 'WH-001', 'description' => 'Receives, stores and releases materials and finished goods', 'level' => 'Junior', 'sort_order' => 10],
            ['department_id' => 6, 'title' => 'Delivery Driver', 'code' => 'DD-001', 'description' => 'Delivers finished goods to customers', 'level' => 'Junior', 'sort_order' => 17],
            ['department_id' => 6, 'title' => 'Utility Worker', 'code' => 'UW-001', 'description' => 'Keeps the plant and its grounds clean and in order', 'level' => 'Junior', 'sort_order' => 18],
        ];

        foreach ($positions as &$pos) {
            $pos['is_active'] = true;
            $pos['created_at'] = now();
            $pos['updated_at'] = now();
        }

        DB::table('job_positions')->insert($positions);
    }
}
