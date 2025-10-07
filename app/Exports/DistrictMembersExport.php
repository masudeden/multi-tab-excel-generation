<?php

namespace App\Exports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use App\Exports\Sheets\UpazilaMembersSheet;

class DistrictMembersExport implements WithMultipleSheets
{
    public function __construct(
        private int $districtId,
        private ?int $upazilaId = null,
        private ?string $upazilaTitle = null // (optional) controller can pass to skip one lookup
    ) {}

    public function sheets(): array
    {
        // -------- Single upazila selected: exactly one sheet --------
        if ($this->upazilaId) {
            // Use passed title if available; otherwise 1 fast scalar lookup (optionally cached briefly)
            $title = $this->upazilaTitle ?: Cache::remember(
                "upazila_name_{$this->upazilaId}",
                now()->addMinutes(10),
                function () {
                    return DB::table('upazilas')
                        ->where('id', $this->upazilaId)
                        ->selectRaw('COALESCE(name_bn, name) AS name')
                        ->value('name');
                }
            );

            $title = $title ?: ('Upazila_' . $this->upazilaId);

            return [
                new UpazilaMembersSheet(
                    $this->districtId,
                    $this->upazilaId,
                    $title
                ),
            ];
        }

        // -------- District only: one sheet per upazila that actually has members --------
        // Single query using WHERE EXISTS (avoids distinct pluck + second query)
        $rows = DB::table('upazilas as u')
            ->select('u.id', DB::raw('COALESCE(u.name_bn, u.name) AS name'))
            ->whereExists(function ($q) {
                $q->from('member_permanent_addresses as pa')
                  ->whereColumn('pa.upazila_id', 'u.id')
                  ->where('pa.district_id', $this->districtId);
            })
            ->orderBy('name')
            ->get();

        if ($rows->isEmpty()) {
            return [
                new UpazilaMembersSheet(
                    $this->districtId,
                    null,
                    'No Upazila'
                ),
            ];
        }

        // Build sheets in sorted order (same output semantics)
        $sheets = [];
        foreach ($rows as $u) {
            $title = $u->name ?: ('Upazila_' . $u->id);
            $sheets[] = new UpazilaMembersSheet(
                $this->districtId,
                (int) $u->id,
                $title
            );
        }

        return $sheets;
    }
}
