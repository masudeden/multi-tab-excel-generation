<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class MemberBrowseController extends Controller
{
    /**
     * List page: sends district list to the Blade.
     */
    public function index()
    {
        // Cache briefly; identical response, fewer DB hits on page reloads
        $districts = Cache::remember('browse_districts_active', now()->addMinutes(10), function () {
            return DB::table('districts')
                ->select('id')
                ->selectRaw('COALESCE(name_bn, name) AS name')
                ->where('status', '1')
                ->orderBy('name')
                ->get();
        });

        return view('members.index', compact('districts'));
    }

    /**
     * Dependent dropdown for upazilas by district.
     */
    public function upazilas(Request $request)
    {
        $request->validate([
            'district_id' => ['required', 'integer'],
        ]);

        $districtId = (int) $request->district_id;

        // Use EXISTS instead of DISTINCT join (better with indexes)
        $upazilas = DB::table('upazilas as u')
            ->whereExists(function ($q) use ($districtId) {
                $q->from('member_permanent_addresses as pa')
                  ->select(DB::raw(1))
                  ->whereColumn('pa.upazila_id', 'u.id')
                  ->where('pa.district_id', $districtId);
            })
            ->select('u.id', 'u.name', 'u.name_bn')
            ->selectRaw('COALESCE(u.name_bn, u.name) AS sort_name')
            ->orderBy('sort_name')
            ->get();

        return response()->json($upazilas);
    }

    public function data(Request $request)
    {
        $draw   = (int)($request->input('draw') ?? 1);
        $start  = max(0, (int)($request->input('start') ?? 0));
        $length = (int)($request->input('length') ?? 10);
        $length = $length > 0 ? min($length, 100) : 10;

        $search      = trim((string)$request->input('search.value', ''));
        $orderColIdx = (int)($request->input('order.0.column', 0));
        $orderDir    = strtolower((string)$request->input('order.0.dir', 'asc'));
        $orderDir    = in_array($orderDir, ['asc','desc'], true) ? $orderDir : 'asc';

        $districtId = $request->filled('district_id') ? (int)$request->district_id : null;
        $upazilaId  = $request->filled('upazila_id')  ? (int)$request->upazila_id  : null;

        // Columns allowed for ORDER BY (indexed/base columns only)
        $orderable = [
            0 => 'n.member_id',
            1 => 'n.nid_no',
            2 => 'n.name',
            3 => 'n.name_bn',
            4 => 'm.mobile_no',
            5 => 'n.fathers_name',
            6 => 'n.mothers_name',
        ];
        $orderBy = $orderable[$orderColIdx] ?? 'n.member_id';

        // ---------- Base (lean) ----------
        $base = DB::table('member_nid_info as n')
            ->join('members as m', 'm.id', '=', 'n.member_id');

        // Address filters via EXISTS (index-friendly)
        if ($districtId || $upazilaId) {
            $base->whereExists(function ($q) use ($districtId, $upazilaId) {
                $q->select(DB::raw(1))
                  ->from('member_permanent_addresses as pa')
                  ->whereColumn('pa.member_id', 'n.member_id');

                if ($districtId) { $q->where('pa.district_id', $districtId); }
                if ($upazilaId)  { $q->where('pa.upazila_id',  $upazilaId); }
            });
        }

        // ---------- Global search ----------
        if ($search !== '') {
            $base->where(function ($q) use ($search) {
                if (ctype_digit($search)) {
                    $q->orWhere('n.member_id', (int)$search)
                      ->orWhere('n.nid_no', 'like', $search.'%')
                      ->orWhere('m.mobile_no', 'like', $search.'%');
                }
                $like = '%'.$search.'%';
                $q->orWhere('n.name', 'like', $like)
                  ->orWhere('n.name_bn', 'like', $like)
                  ->orWhere('n.fathers_name', 'like', $like)
                  ->orWhere('n.mothers_name', 'like', $like);
            });
        }

        // ---------- Counts ----------
        // Keep semantics identical (recordsTotal == recordsFiltered in your current code)
        $recordsFiltered = (int) (clone $base)->count('n.member_id');
        $recordsTotal    = $recordsFiltered;

        // ---------- Page (with label joins deferred) ----------
        $pageRows = (clone $base)
            ->select([
                'n.member_id',
                'n.nid_no',
                'n.name',
                'n.name_bn',
                'm.mobile_no',
                'n.fathers_name',
                'n.mothers_name',
            ])
            ->orderBy($orderBy, $orderDir)
            ->skip($start)
            ->take($length)
            ->get();

        if ($pageRows->isEmpty()) {
            return response()->json([
                'draw'            => $draw,
                'recordsTotal'    => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data'            => [],
            ]);
        }

        // ---------- Latest address labels for current page only ----------
        $memberIds = $pageRows->pluck('member_id')->unique()->values();

        // Build small subquery for latest address per member on this page
        $latestAddrInline = DB::table('member_permanent_addresses as pa')
            ->select('pa.member_id', DB::raw('MAX(pa.id) as max_id'))
            ->whereIn('pa.member_id', $memberIds)
            ->groupBy('pa.member_id');

        // Join via joinSub (avoids raw SQL + mergeBindings)
        $addrRows = DB::query()
            ->fromSub($latestAddrInline, 't')
            ->join('member_permanent_addresses as pa', function ($j) {
                $j->on('pa.member_id', '=', 't.member_id')
                  ->on('pa.id', '=', 't.max_id');
            })
            ->leftJoin('upazilas as u',  'u.id', '=', 'pa.upazila_id')
            ->leftJoin('districts as d', 'd.id', '=', 'pa.district_id')
            ->select([
                'pa.member_id',
            ])
            ->selectRaw('COALESCE(u.name_bn, u.name) AS upazila_name')
            ->selectRaw('COALESCE(d.name_bn, d.name) AS district_name')
            ->get()
            ->keyBy('member_id');

        // ---------- Merge labels ----------
        $data = $pageRows->map(function ($r) use ($addrRows) {
            $addr = $addrRows->get($r->member_id);
            $r->upazila_name  = $addr->upazila_name  ?? null;
            $r->district_name = $addr->district_name ?? null;
            return $r;
        });

        return response()->json([
            'draw'            => $draw,
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $data,
        ]);
    }
}
