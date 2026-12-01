<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Traits\ApiResponse;
use App\Models\Dantel;
use App\Models\FeeDistribution;
use Carbon\Carbon;

class DantelController extends Controller
{

    use ApiResponse;
    public function createDantel(Request $request)
    {
        $request->validate([
            'name' => 'required',
        ]);
        $dantel = Dantel::create([
            'name' => $request->name,
        ]);
        return $this->successResponse($dantel, 'Dantel berhasil dibuat', 201);
    }
    public function getDantel(Request $request)
    {
        $search = $request->search ?? '';
        $limit = $request->limit ?? 10;
        $dantel = Dantel::where('name', 'like', '%' . $search . '%')
            ->whereNull('deleted_at')
            ->paginate($limit);

        $dantelIds = $dantel->getCollection()->pluck('id')->filter()->values();

        $feeTotals = [];
        if ($dantelIds->isNotEmpty()) {
            $feeTotals = FeeDistribution::query()
                ->whereIn('recipient_id', $dantelIds)
                ->where(function ($q) {
                    $q->whereRaw("LOWER(REPLACE(REPLACE(REPLACE(recipient_type, '-', ''), '_', ''), ' ', '')) IN ('dental', 'dantel')");
                })
                ->selectRaw('recipient_id, SUM(amount) as total_fee')
                ->groupBy('recipient_id')
                ->pluck('total_fee', 'recipient_id')
                ->toArray();
        }

        $dantel->getCollection()->transform(function ($item) use ($feeTotals) {
            $item->total_fee = (float) ($feeTotals[$item->id] ?? 0);
            return $item;
        });

        return $this->successResponseWithPagination($dantel, 'Dantel berhasil diambil', 200);
    }
    public function updateDantel(Request $request, $id)
    {
        $dantel = Dantel::find($id);
        if (!$dantel) {
            return $this->errorResponse('Dantel tidak ditemukan', 404);
        }
        if ($dantel->deleted_at) {
            return $this->errorResponse('Dantel tidak aktif', 401);
        }
        if ($request->has('name')) {
            $dantel->name = $request->name;
        }
        $dantel->updated_at = now();
        $dantel->save();
        return $this->successResponse($dantel, 'Dantel berhasil diubah', 200);
    }
    public function softDeleteDantel(Request $request, $id)
    {
        $dantel = Dantel::find($id);
        if (!$dantel) {
            return $this->errorResponse('Dantel tidak ditemukan', 404);
        }
        if ($dantel->deleted_at) {
            return $this->errorResponse('Dantel tidak aktif', 401);
        }
        $dantel->deleted_at = now();
        $dantel->save();
        return $this->successResponse($dantel, 'Dantel berhasil dihapus', 200);
    }

    /**
     * Pendapatan dantel per bulan dari fee_distributions existing (tanpa ubah schema).
     */
    public function getDantelPendapatan(Request $request, $id)
    {
        $request->validate([
            'year' => 'nullable|integer|min:2000|max:2100',
        ]);

        $dantel = Dantel::whereNull('deleted_at')->find($id);
        if (!$dantel) {
            return $this->errorResponse('Dantel tidak ditemukan', 404);
        }

        $year = (int) ($request->year ?? Carbon::now()->year);
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $end = Carbon::create($year, 12, 31)->endOfDay();

        $rows = FeeDistribution::query()
            ->join('transaksis', 'fee_distributions.transaksi_id', '=', 'transaksis.id')
            ->whereNull('transaksis.deleted_at')
            ->where('fee_distributions.recipient_id', $dantel->id)
            ->where(function ($q) {
                $q->whereRaw("LOWER(REPLACE(REPLACE(REPLACE(fee_distributions.recipient_type, '-', ''), '_', ''), ' ', '')) IN ('dental', 'dantel')");
            })
            ->whereBetween('transaksis.created_at', [$start, $end])
            ->selectRaw("DATE_FORMAT(transaksis.created_at, '%Y-%m') as bulan_key, SUM(fee_distributions.amount) as total_amount, COUNT(fee_distributions.id) as total_count")
            ->groupByRaw("DATE_FORMAT(transaksis.created_at, '%Y-%m')")
            ->orderBy('bulan_key')
            ->get()
            ->keyBy('bulan_key');

        $monthNames = [
            1 => 'Januari',
            2 => 'Februari',
            3 => 'Maret',
            4 => 'April',
            5 => 'Mei',
            6 => 'Juni',
            7 => 'Juli',
            8 => 'Agustus',
            9 => 'September',
            10 => 'Oktober',
            11 => 'November',
            12 => 'Desember',
        ];

        $monthly = [];
        $totalAmount = 0;
        $totalCount = 0;

        for ($month = 1; $month <= 12; $month++) {
            $key = sprintf('%04d-%02d', $year, $month);
            $amount = (float) ($rows[$key]->total_amount ?? 0);
            $count = (int) ($rows[$key]->total_count ?? 0);
            $totalAmount += $amount;
            $totalCount += $count;

            $monthly[] = [
                'month' => $month,
                'month_key' => $key,
                'label' => $monthNames[$month],
                'total_amount' => $amount,
                'total_count' => $count,
            ];
        }

        return $this->successResponse([
            'dantel' => [
                'id' => $dantel->id,
                'name' => $dantel->name,
            ],
            'year' => $year,
            'summary' => [
                'total_amount' => $totalAmount,
                'total_count' => $totalCount,
            ],
            'monthly' => $monthly,
        ], 'Pendapatan dantel berhasil diambil', 200);
    }
}
