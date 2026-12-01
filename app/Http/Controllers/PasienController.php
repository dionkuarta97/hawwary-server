<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Traits\ApiResponse;
use App\Models\Pasien;
use App\Models\Tranksaksi;

class PasienController extends Controller
{
    //
    use ApiResponse;
    public function createPasien(Request $request)
    {
        $request->validate([
            'nama' => 'required',
            'domisili' => 'required',
            'tanggal_lahir' => 'nullable|date',
            'jenis_kelamin' => 'nullable|string',
        ]);



        $pasien = Pasien::create([
            'no_rm' => $request->no_rm,
            'nama' => $request->nama,
            'domisili' => $request->domisili,
            'tanggal_lahir' => $request->tanggal_lahir,
            'jenis_kelamin' => $request->jenis_kelamin,
            'no_hp' => $request->no_hp,
            'nik' => $request->nik,
        ]);

        return $this->successResponse($pasien, 'Pasien berhasil dibuat', 201);
    }

    public function getPasien(Request $request)
    {
        $search = $request->search ?? '';
        $no_rm = $request->no_rm ?? null;
        $limit = $request->limit ?? 10;

        $query = Pasien::whereNull('deleted_at');

        if (!empty($search)) {
            $query->where('nama', 'like', '%' . $search . '%');
        }
        if ($no_rm !== null) {
            $query->where('no_rm', $no_rm);
        }

        $pasien = $query->paginate($limit);
        return $this->successResponseWithPagination($pasien, 'Pasien berhasil diambil', 200);
    }

    public function updatePasien(Request $request, $id)
    {
        $pasien = Pasien::find($id);
        if (!$pasien) {
            return $this->errorResponse('Pasien tidak ditemukan', 404);
        }
        if ($pasien->deleted_at) {
            return $this->errorResponse('Pasien tidak aktif', 401);
        }
        if ($request->has('nama')) {
            $pasien->nama = $request->nama;
        }
        if ($request->has('domisili')) {
            $pasien->domisili = $request->domisili;
        }
        if ($request->has('tanggal_lahir')) {
            $pasien->tanggal_lahir = $request->tanggal_lahir;
        }
        if ($request->has('jenis_kelamin')) {
            $pasien->jenis_kelamin = $request->jenis_kelamin;
        }
        if ($request->has('no_hp')) {
            $pasien->no_hp = $request->no_hp;
        }
        if ($request->has('nik')) {
            $pasien->nik = $request->nik;
        }
        $pasien->updated_at = now();
        $pasien->save();
        return $this->successResponse($pasien, 'Pasien berhasil diubah', 200);
    }

    public function getPasienById(Request $request, $id)
    {
        $pasien = Pasien::find($id);
        if (!$pasien) {
            return $this->errorResponse('Pasien tidak ditemukan', 404);
        }
        return $this->successResponse($pasien, 'Pasien berhasil diambil', 200);
    }

    public function getNoRm(Request $request)
    {
        // Ambil nomor RM terakhir dari database
        $lastNoRm = Pasien::whereNull('deleted_at')
            ->orderBy('no_rm', 'desc')
            ->value('no_rm');

        // Jika belum ada data, mulai dari 1
        // Jika ada data, tambahkan 1
        $newNoRm = $lastNoRm ? $lastNoRm + 1 : 1;

        // Pastikan nomor RM tidak duplicate
        $maxAttempts = 10; // Maksimal 10 percobaan untuk mencegah infinite loop
        $attempts = 0;

        while ($attempts < $maxAttempts) {
            // Cek apakah nomor RM sudah ada
            $exists = Pasien::where('no_rm', $newNoRm)
                ->whereNull('deleted_at')
                ->exists();

            if (!$exists) {
                // Nomor RM belum ada, aman untuk digunakan
                break;
            }

            // Nomor RM sudah ada, coba nomor berikutnya
            $newNoRm++;
            $attempts++;
        }

        // Jika masih duplicate setelah max attempts, return error
        if ($attempts >= $maxAttempts) {
            return $this->errorResponse('Gagal menghasilkan nomor RM unik', 500);
        }

        return $this->successResponse([
            'no_rm' => $newNoRm
        ], 'Nomor RM berhasil diambil', 200);
    }

    /**
     * Riwayat rekam layanan pasien dari data transaksi existing (tanpa ubah schema).
     */
    public function getPasienRiwayat($id)
    {
        $pasien = Pasien::whereNull('deleted_at')->find($id);
        if (!$pasien) {
            return $this->errorResponse('Pasien tidak ditemukan', 404);
        }

        $transaksis = Tranksaksi::where('pasien_id', $pasien->id)
            ->whereNull('deleted_at')
            ->with([
                'docter:id,name',
                'dantel:id,name',
                'operational:id,transaksi_id,name,amount,status',
            ])
            ->orderBy('created_at', 'desc')
            ->get();

        $sukses = $transaksis->where('status', 'sukses');

        $riwayat = $transaksis->map(function ($item) {
            return [
                'id' => $item->id,
                'tanggal' => optional($item->created_at)->format('Y-m-d H:i:s'),
                'status' => $item->status,
                'description' => $item->description,
                'total_amount' => (float) $item->total_amount,
                'net_amount' => (float) $item->net_amount,
                'dokter' => $item->docter ? [
                    'id' => $item->docter->id,
                    'name' => $item->docter->name,
                ] : null,
                'dantel' => $item->dantel ? [
                    'id' => $item->dantel->id,
                    'name' => $item->dantel->name,
                ] : null,
                'modal' => $item->operational ? [
                    'id' => $item->operational->id,
                    'name' => $item->operational->name,
                    'amount' => (float) $item->operational->amount,
                    'status' => $item->operational->status,
                ] : null,
            ];
        })->values();

        return $this->successResponse([
            'pasien' => [
                'id' => $pasien->id,
                'no_rm' => $pasien->no_rm,
                'nama' => $pasien->nama,
                'domisili' => $pasien->domisili,
                'tanggal_lahir' => $pasien->tanggal_lahir,
                'no_hp' => $pasien->no_hp,
                'jenis_kelamin' => $pasien->jenis_kelamin,
                'nik' => $pasien->nik,
                'created_at' => optional($pasien->created_at)->format('Y-m-d H:i:s'),
            ],
            'summary' => [
                'total_kunjungan' => $transaksis->count(),
                'total_sukses' => $sukses->count(),
                'total_pending' => $transaksis->where('status', 'pending')->count(),
                'total_gagal' => $transaksis->where('status', 'gagal')->count(),
                'total_pendapatan' => (float) $sukses->sum('total_amount'),
                'kunjungan_terakhir' => optional($transaksis->first())->created_at
                    ? $transaksis->first()->created_at->format('Y-m-d H:i:s')
                    : null,
            ],
            'riwayat' => $riwayat,
        ], 'Riwayat layanan pasien berhasil diambil', 200);
    }

    public function getPasienForOwner(Request $request)
    {
        // Buat query dengan filter
        $query = $this->buildPasienQuery($request);

        // Tambahkan withCount untuk transaksi
        $query->withCount([
            'transaksi' => function ($q) {
                $q->whereNull('deleted_at');
            }
        ]);

        // Order berdasarkan created_at (default desc)
        $order = $request->order ?? 'desc';
        $orderby = $request->orderby ?? 'created_at';

        // Jika order by total_transaksi, gunakan transaksi_count
        if ($orderby === 'total_transaksi') {
            $query->orderBy('transaksi_count', $order);
        } else {
            $query->orderBy($orderby, $order);
        }

        // Pagination
        $limit = $request->limit ?? 10;
        $pasiens = $query->paginate($limit);

        // Transform data untuk menambahkan total_transaksi
        $items = collect($pasiens->items())->map(function ($pasien) {
            $pasien->total_transaksi = $pasien->transaksi_count;
            unset($pasien->transaksi_count);
            return $pasien;
        });

        // Statistik pasien yang order lebih dari 1x
        $pasienLoyalQuery = $this->buildPasienQuery($request);
        $pasienLoyal = $pasienLoyalQuery->has('transaksi', '>', 1)->count();

        // Statistik pasien baru bulan ini
        $startOfMonth = now()->startOfMonth();
        $endOfMonth = now()->endOfMonth();
        $pasienBaruQuery = $this->buildPasienQuery($request);
        $pasienBaru = $pasienBaruQuery->whereBetween('created_at', [$startOfMonth, $endOfMonth])->count();

        // Total semua pasien
        $totalPasienQuery = $this->buildPasienQuery($request);
        $totalPasien = $totalPasienQuery->count();

        return $this->successResponseWithPagination([
            'data' => $items,
            'current_page' => $pasiens->currentPage(),
            'per_page' => $pasiens->perPage(),
            'total' => $pasiens->total(),
            'last_page' => $pasiens->lastPage(),
            'from' => $pasiens->firstItem(),
            'to' => $pasiens->lastItem(),
            'statistics' => [
                'total' => $totalPasien,
                'pasien_loyal' => $pasienLoyal,
                'pasien_baru_bulan_ini' => $pasienBaru,
            ]
        ], 'Data pasien berhasil diambil', 200);
    }

    private function buildPasienQuery(Request $request)
    {
        $query = Pasien::query();


        // Filter berdasarkan search (nama, no_rm, domisili, nik, no_hp)
        if ($request->has('search') && !empty($request->search)) {
            $searchTerm = $request->search;
            $query->where(function ($q) use ($searchTerm) {
                $q->where('nama', 'like', '%' . $searchTerm . '%')
                    ->orWhere('no_rm', 'like', '%' . $searchTerm . '%')
                    ->orWhere('domisili', 'like', '%' . $searchTerm . '%')
                    ->orWhere('nik', 'like', '%' . $searchTerm . '%')
                    ->orWhere('no_hp', 'like', '%' . $searchTerm . '%');
            });
        }

        // Filter berdasarkan nomor RM
        if ($request->has('no_rm')) {
            $query->where('no_rm', $request->no_rm);
        }

        // Filter berdasarkan jenis kelamin
        if ($request->has('jenis_kelamin')) {
            $query->where('jenis_kelamin', $request->jenis_kelamin);
        }

        // Filter soft deleted records
        $query->whereNull('deleted_at');

        return $query;
    }
}
