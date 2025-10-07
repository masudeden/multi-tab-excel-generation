<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\DistrictMembersExport;
use Illuminate\Support\Str;

class MemberExportController extends Controller
{
    /**
     * Queue an export:
     * - If only district_id given  -> multi-sheet (all upazilas of the district)
     * - If upazila_id also given   -> single-sheet (only that upazila)
     * Return shape unchanged: { status: 'queued', file: '...' }
     */
    public function queue(Request $request)
    {
        $data = $request->validate([
            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'upazila_id'  => ['nullable', 'integer', 'exists:upazilas,id'],
        ]);

        $districtId = (int) $data['district_id'];
        $upazilaId  = $data['upazila_id'] ? (int) $data['upazila_id'] : null;

        // --------- FAST PATH: single query for both names (+ validation that upazila belongs to district) ----------
        $row = DB::table('districts as d')
            ->leftJoin('upazilas as u', function ($join) use ($upazilaId) {
                // only join/validate a specific upazila when provided
                $join->on('u.id', '=', DB::raw((int) ($upazilaId ?? 0)));
                $join->on('u.district_id', '=', 'd.id');
            })
            ->where('d.id', $districtId)
            ->selectRaw('COALESCE(d.name_bn, d.name) as district_name, COALESCE(u.name_bn, u.name) as upazila_name')
            ->first();

        if (!$row || !$row->district_name) {
            return response()->json(['status' => 'error', 'message' => 'Invalid district'], 422);
        }

        if ($upazilaId && !$row->upazila_name) {
            // upazila exists (validation) but not under the given district (join failed)
            return response()->json([
                'status'  => 'error',
                'message' => 'Selected upazila does not belong to the selected district.',
            ], 422);
        }

        $districtName = $row->district_name;
        $upazilaTitle = $upazilaId ? $row->upazila_name : null;

        // --------- Filename (safe + unique) ----------
        $safeDistrict = Str::slug($districtName, '_') ?: ('district_' . $districtId);
        $suffix       = $upazilaTitle ? '_' . (Str::slug($upazilaTitle, '_') ?: ('upazila_' . $upazilaId)) : '';
        $timestamp    = now()->format('Ymd_His');
        // short random segment further reduces any collision risk in concurrent requests
        $rand         = Str::lower(Str::random(4));
        $filename     = "members_{$safeDistrict}{$suffix}_{$timestamp}_{$rand}.xlsx";

        // --------- Storage setup (minimize calls) ----------
        $diskName = config('filesystems.default', 'local');
        $disk     = Storage::disk($diskName);

        // create dir once; no pre-exists() check (saves one syscall)
        $folder = 'exports';
        $disk->makeDirectory($folder);

        $path    = "{$folder}/{$filename}";
        $writer  = \Maatwebsite\Excel\Excel::XLSX;

        // --------- Queue export (non-blocking), same behavior/shape ----------
        Excel::queue(new DistrictMembersExport($districtId, $upazilaId), $path, $diskName, $writer)
            ->chain([
                // optionally: dispatch follow-up job(s) here
            ]);

        return response()->json([
            'status' => 'queued',
            'file'   => $filename,
        ]);
    }

    /**
     * Polling status endpoint. Return shape unchanged: { status: 'ready' | 'pending' }
     */
    public function status(Request $request)
    {
        $request->validate([
            'file' => ['required', 'string'],
        ]);

        $disk = Storage::disk(config('filesystems.default', 'local'));
        $file = 'exports/' . basename($request->input('file'));

        return response()->json([
            'status' => $disk->exists($file) ? 'ready' : 'pending',
        ]);
    }

    /**
     * Download endpoint. Same behavior, just uses configured disk consistently.
     */
    public function download(string $file)
    {
        $disk = Storage::disk(config('filesystems.default', 'local'));
        $path = 'exports/' . basename($file);

        abort_unless($disk->exists($path), 404);

        return $disk->download($path);
    }
}
