<?php

namespace App\Exports\Sheets;

use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;

class UpazilaMembersSheet extends StringValueBinder implements
    FromQuery,
    WithHeadings,
    WithMapping,
    WithTitle,
    WithCustomChunkSize,
    WithColumnWidths,
    WithColumnFormatting,
    WithCustomValueBinder
{
    public function __construct(
        private int $districtId,
        private ?int $upazilaId,
        private string $sheetTitle
    ) {}

    public function title(): string
    {
        $t = mb_substr($this->sheetTitle, 0, 31);
        return $t !== '' ? $t : 'Members';
    }

    public function headings(): array
    {
        return ['ID','NID','Name','Name Bangla','Mobile','Father','Mother','Upazila','District'];
    }

    // Keep 5k chunks (usually a good throughput/memory balance)
    public function chunkSize(): int
    {
        return 5000;
    }

    // Fixed widths (faster than autosize)
    public function columnWidths(): array
    {
        return [
            'A' => 10, // ID
            'B' => 22, // NID
            'C' => 24, // Name
            'D' => 28, // Name Bangla
            'E' => 18, // Mobile
            'F' => 24, // Father
            'G' => 24, // Mother
            'H' => 22, // Upazila
            'I' => 22, // District
        ];
    }

    // Force text for NID & Mobile to preserve leading zeros
    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'E' => NumberFormat::FORMAT_TEXT,
        ];
    }

    public function query()
    {
        /**
         * Latest address per member *within the requested scope* (district and optional upazila).
         * This replaces EXISTS + later join, pruning early and joining fewer rows overall.
         * MySQL 5.7-safe (no window functions).
         */
        $addrScope = DB::table('member_permanent_addresses as pa')
            ->where('pa.district_id', $this->districtId)
            ->when($this->upazilaId, function ($q) {
                $q->where('pa.upazila_id', $this->upazilaId);
            })
            ->select('pa.member_id', DB::raw('MAX(pa.id) as max_id'))
            ->groupBy('pa.member_id');

        $q = DB::table('member_nid_info as n')
            ->join('members as m', 'm.id', '=', 'n.member_id')

            // Only keep members that have an address in-scope, and get their latest in-scope address id
            ->joinSub($addrScope, 't', function ($j) {
                $j->on('t.member_id', '=', 'n.member_id');
            })

            // Join that specific in-scope latest address row
            ->join('member_permanent_addresses as pa', function ($j) {
                $j->on('pa.id', '=', 't.max_id');
            })

            // Names for display (Bangla fallback)
            ->leftJoin('upazilas as u',  'u.id', '=', 'pa.upazila_id')
            ->leftJoin('districts as d', 'd.id', '=', 'pa.district_id')

            ->select([
                'n.member_id',
                'n.nid_no',
                'n.name',
                'n.name_bn',
                'm.mobile_no',
                'n.fathers_name',
                'n.mothers_name',
            ])
            ->selectRaw('COALESCE(u.name_bn, u.name) AS upazila_name')
            ->selectRaw('COALESCE(d.name_bn, d.name) AS district_name')
            ->orderBy('n.member_id', 'asc');

        return $q;
    }

    public function map($row): array
    {
        // Minimal mapping; cast to string for text columns
        return [
            (int) $row->member_id,
            (string) $row->nid_no,
            $row->name,
            $row->name_bn,
            (string) $row->mobile_no,
            $row->fathers_name,
            $row->mothers_name,
            $row->upazila_name,
            $row->district_name,
        ];
    }
}
