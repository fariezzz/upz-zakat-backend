<?php

namespace App\Http\Controllers;

use App\Models\Muzakki;
use App\Models\Pegawai;
use App\Services\PegawaiImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PegawaiController extends Controller
{
    // POST /api/public/pegawai/lookup — pencarian aman berdasarkan NIP + Tanggal Lahir
    public function publicLookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nip'           => 'required|string|max:30',
            'tanggal_lahir' => 'required|date_format:Y-m-d',
        ]);

        $cleanNip = preg_replace('/\D/', '', $validated['nip']) ?? '';
        if (strlen($cleanNip) < 8) {
            return response()->json([
                'message' => 'Format NIP tidak valid.',
            ], 422);
        }

        $pegawai = Pegawai::where('nip', $cleanNip)->first();

        $inputDate = $validated['tanggal_lahir'];
        $inputDateDigits = str_replace('-', '', $inputDate);
        $storedDate = $pegawai?->tanggal_lahir?->format('Y-m-d');
        $nipPrefix = substr($cleanNip, 0, 8);

        $isMatch = $pegawai !== null && (
            ($storedDate !== null && $storedDate === $inputDate) ||
            ($nipPrefix === $inputDateDigits)
        );

        if (!$isMatch) {
            return response()->json([
                'message' => 'Kombinasi NIP dan Tanggal Lahir tidak ditemukan dalam data kepegawaian UNSIL. Pastikan data yang dimasukkan sudah sesuai.',
            ], 404);
        }

        return response()->json([
            'data' => $this->formatPegawai($pegawai, $storedDate ?? $inputDate),
        ]);
    }

    // GET /api/pegawai — daftar data awal pegawai (khusus Admin)
    public function index(Request $request): JsonResponse
    {
        $like = Muzakki::likeOperator();
        $query = Pegawai::query();

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search, $like) {
                $q->where('nama', $like, "%{$search}%")
                    ->orWhere('nip', $like, "%{$search}%")
                    ->orWhere('nik', $like, "%{$search}%")
                    ->orWhere('fakultas', $like, "%{$search}%")
                    ->orWhere('unit_kerja', $like, "%{$search}%")
                    ->orWhere('jabatan', $like, "%{$search}%")
                    ->orWhere('email', $like, "%{$search}%")
                    ->orWhere('no_hp', $like, "%{$search}%");
            });
        }

        if ($kategori = trim((string) $request->query('kategori', ''))) {
            $query->where('kategori', $like, $kategori);
        }

        if ($fakultas = trim((string) $request->query('fakultas', ''))) {
            $query->where('fakultas', $fakultas);
        }

        if ($status = trim((string) $request->query('status_kepegawaian', ''))) {
            $query->where('status_kepegawaian', $like, $status);
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $paginator = $query->orderBy('nama')->paginate($perPage);

        // Kumpulan NIP muzakki terdaftar untuk menandai pegawai yang sudah mendaftar
        $registeredNips = Muzakki::where('tipe_muzakki', 'terdaftar')
            ->whereNotNull('nip')
            ->pluck('nip')
            ->map(fn ($nip) => preg_replace('/\D/', '', (string) $nip))
            ->filter()
            ->flip();

        $items = collect($paginator->items())->map(function (Pegawai $p) use ($registeredNips) {
            $formatted = $this->formatPegawai($p);
            $cleanNip = preg_replace('/\D/', '', (string) $p->nip);
            $formatted['sudah_muzakki'] = $cleanNip !== '' && $registeredNips->has($cleanNip);
            return $formatted;
        });

        $totalPegawai = Pegawai::count();
        $totalDosen = Pegawai::where('kategori', $like, '%dosen%')->count();
        $totalTendik = Pegawai::where('kategori', $like, '%tendik%')->count();

        $totalTerdaftarMuzakki = $registeredNips->isEmpty()
            ? 0
            : Pegawai::whereNotNull('nip')
                ->pluck('nip')
                ->filter(fn ($nip) => $registeredNips->has(preg_replace('/\D/', '', (string) $nip)))
                ->count();

        $fakultasList = Pegawai::whereNotNull('fakultas')
            ->where('fakultas', '!=', '')
            ->distinct()
            ->orderBy('fakultas')
            ->pluck('fakultas')
            ->values();

        $kategoriList = Pegawai::whereNotNull('kategori')
            ->where('kategori', '!=', '')
            ->distinct()
            ->orderBy('kategori')
            ->pluck('kategori')
            ->values();

        return response()->json([
            'data'    => $items,
            'meta'    => [
                'current_page'            => $paginator->currentPage(),
                'last_page'               => $paginator->lastPage(),
                'per_page'                => $paginator->perPage(),
                'total'                   => $paginator->total(),
                'total_pegawai'           => $totalPegawai,
                'total_dosen'             => $totalDosen,
                'total_tendik'            => $totalTendik,
                'total_terdaftar_muzakki' => $totalTerdaftarMuzakki,
            ],
            'filters' => [
                'fakultas_list' => $fakultasList,
                'kategori_list' => $kategoriList,
            ],
        ]);
    }

    // POST /api/pegawai — tambah data awal pegawai baru (khusus Admin)
    public function store(Request $request): JsonResponse
    {
        $payload = $this->validateAndNormalizePayload($request);
        $pegawai = Pegawai::create($payload);

        return response()->json([
            'message' => 'Data pegawai berhasil ditambahkan.',
            'data'    => $this->formatPegawai($pegawai),
        ], 201);
    }

    // PUT /api/pegawai/{pegawai} — perbarui data awal pegawai (khusus Admin)
    public function update(Request $request, Pegawai $pegawai): JsonResponse
    {
        $payload = $this->validateAndNormalizePayload($request, $pegawai->id);
        $pegawai->update($payload);

        return response()->json([
            'message' => 'Data pegawai berhasil diperbarui.',
            'data'    => $this->formatPegawai($pegawai->fresh()),
        ]);
    }

    // DELETE /api/pegawai/{pegawai} — hapus data awal pegawai (tidak menghapus muzakki/akun)
    public function destroy(Pegawai $pegawai): JsonResponse
    {
        $nama = $pegawai->nama;
        $pegawai->delete();

        return response()->json([
            'message' => "Data pegawai {$nama} berhasil dihapus.",
        ]);
    }

    // POST /api/pegawai/import — impor massal pegawai dari Excel (.xlsx/.xls)
    public function importExcel(Request $request, PegawaiImportService $importService): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls|max:10240',
        ], [
            'file.required' => 'File Excel wajib diunggah.',
            'file.mimes'    => 'Format file harus .xlsx atau .xls.',
            'file.max'      => 'Ukuran file maksimal 10 MB.',
        ]);

        try {
            $summary = $importService->importFromPath($request->file('file')->getRealPath(), false);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Gagal memproses file Excel: ' . $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'message' => "Impor selesai: {$summary['imported']} pegawai diproses ({$summary['created']} baru, {$summary['updated']} diperbarui).",
            'summary' => $summary,
        ]);
    }

    // GET /api/pegawai/template — unduh template Excel data awal pegawai
    public function downloadTemplate(PegawaiImportService $importService): StreamedResponse
    {
        $spreadsheet = $importService->createTemplateSpreadsheet();

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'template-pegawai-unsil.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function validateAndNormalizePayload(Request $request, ?int $ignoreId = null): array
    {
        $rawNip = preg_replace('/\D/', '', (string) $request->input('nip', '')) ?? '';
        $rawNik = preg_replace('/\D/', '', (string) $request->input('nik', '')) ?? '';

        $request->merge([
            'nip' => $rawNip,
            'nik' => $rawNik !== '' ? $rawNik : null,
        ]);

        $validated = $request->validate([
            'nip' => [
                'required',
                'string',
                'min:8',
                'max:30',
                Rule::unique('pegawai', 'nip')->ignore($ignoreId),
            ],
            'nik'                            => ['nullable', 'string', 'regex:/^\d{16}$/'],
            'nama'                           => 'required|string|max:150',
            'status_kepegawaian'             => 'nullable|string|max:50',
            'kategori'                       => 'nullable|string|max:50',
            'fakultas'                       => 'nullable|string|max:150',
            'kode_fakultas'                  => 'nullable|string|max:20',
            'unit_kerja'                     => 'nullable|string|max:255',
            'jabatan'                        => 'nullable|string|max:200',
            'pangkat'                        => 'nullable|string|max:100',
            'golongan'                       => 'nullable|string|max:50',
            'nidn'                           => 'nullable|string|max:30',
            'jenis_kelamin'                  => ['nullable', Rule::in(['Laki-laki', 'Perempuan'])],
            'tempat_lahir'                   => 'nullable|string|max:100',
            'tanggal_lahir'                  => 'required|date_format:Y-m-d',
            'no_hp'                          => 'nullable|string|max:25',
            'email'                          => 'nullable|email|max:150',
            'npwp'                           => 'nullable|string|max:40',
            'alamat_lengkap'                 => 'nullable|string|max:500',
            'gaji_pokok'                     => 'nullable|integer|min:0',
            'tunjangan_fungsional'           => 'nullable|integer|min:0',
            'tunjangan_profesi'              => 'nullable|integer|min:0',
            'tunjangan_jabatan_struktural'   => 'nullable|integer|min:0',
            'tunjangan_dosen_tugas_tambahan' => 'nullable|integer|min:0',
            'tunjangan_kinerja'              => 'nullable|integer|min:0',
        ], [
            'nip.required'             => 'NIP wajib diisi.',
            'nip.min'                  => 'NIP minimal terdiri dari 8 digit angka.',
            'nip.unique'               => 'NIP ini sudah terdaftar dalam data kepegawaian.',
            'nik.regex'                => 'NIK harus terdiri dari 16 digit angka.',
            'nama.required'            => 'Nama lengkap pegawai wajib diisi.',
            'tanggal_lahir.required'   => 'Tanggal lahir wajib diisi untuk verifikasi pencarian data.',
            'tanggal_lahir.date_format'=> 'Format tanggal lahir harus YYYY-MM-DD.',
            'email.email'              => 'Format email tidak valid.',
        ]);

        $gajiPokok = (int) ($validated['gaji_pokok'] ?? 0);
        $tunjFung = (int) ($validated['tunjangan_fungsional'] ?? 0);
        $tunjProf = (int) ($validated['tunjangan_profesi'] ?? 0);
        $tunjJab = (int) ($validated['tunjangan_jabatan_struktural'] ?? 0);
        $tunjDosen = (int) ($validated['tunjangan_dosen_tugas_tambahan'] ?? 0);
        $tunjTukin = (int) ($validated['tunjangan_kinerja'] ?? 0);

        return [
            'nip'                            => $validated['nip'],
            'nik'                            => $validated['nik'] ?? null,
            'nama'                           => trim($validated['nama']),
            'status_kepegawaian'             => $this->nullableTrim($validated['status_kepegawaian'] ?? null),
            'kategori'                       => $this->nullableTrim($validated['kategori'] ?? null) ?? 'Dosen',
            'fakultas'                       => $this->nullableTrim($validated['fakultas'] ?? null),
            'kode_fakultas'                  => $this->nullableTrim($validated['kode_fakultas'] ?? null),
            'unit_kerja'                     => $this->nullableTrim($validated['unit_kerja'] ?? null),
            'jabatan'                        => $this->nullableTrim($validated['jabatan'] ?? null),
            'pangkat'                        => $this->nullableTrim($validated['pangkat'] ?? null),
            'golongan'                       => $this->nullableTrim($validated['golongan'] ?? null),
            'nidn'                           => $this->nullableTrim($validated['nidn'] ?? null),
            'jenis_kelamin'                  => $validated['jenis_kelamin'] ?? null,
            'tempat_lahir'                   => $this->nullableTrim($validated['tempat_lahir'] ?? null),
            'tanggal_lahir'                  => $validated['tanggal_lahir'],
            'no_hp'                          => $this->nullableTrim($validated['no_hp'] ?? null),
            'email'                          => $this->nullableTrim($validated['email'] ?? null),
            'npwp'                           => $this->nullableTrim($validated['npwp'] ?? null),
            'alamat_lengkap'                 => $this->nullableTrim($validated['alamat_lengkap'] ?? null),
            'gaji_pokok'                     => $gajiPokok,
            'tunjangan_fungsional'           => $tunjFung,
            'tunjangan_profesi'              => $tunjProf,
            'tunjangan_jabatan_struktural'   => $tunjJab,
            'tunjangan_dosen_tugas_tambahan' => $tunjDosen,
            'tunjangan_kinerja'              => $tunjTukin,
            'total_penghasilan'              => $gajiPokok + $tunjFung + $tunjProf + $tunjJab + $tunjDosen + $tunjTukin,
        ];
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        return $trimmed !== '' ? $trimmed : null;
    }

    private function formatPegawai(Pegawai $pegawai, ?string $fallbackDate = null): array
    {
        return [
            'id'                             => $pegawai->id,
            'nip'                            => $pegawai->nip,
            'nik'                            => $pegawai->nik,
            'nama'                           => $pegawai->nama,
            'status_kepegawaian'             => $pegawai->status_kepegawaian,
            'kategori'                       => $pegawai->kategori,
            'fakultas'                       => $pegawai->fakultas,
            'kode_fakultas'                  => $pegawai->kode_fakultas,
            'unit_kerja'                     => $pegawai->unit_kerja,
            'jabatan'                        => $pegawai->jabatan,
            'pangkat'                        => $pegawai->pangkat,
            'golongan'                       => $pegawai->golongan,
            'nidn'                           => $pegawai->nidn,
            'jenis_kelamin'                  => $pegawai->jenis_kelamin,
            'tempat_lahir'                   => $pegawai->tempat_lahir,
            'tanggal_lahir'                  => $pegawai->tanggal_lahir?->format('Y-m-d') ?? $fallbackDate,
            'no_hp'                          => $pegawai->no_hp,
            'email'                          => $pegawai->email,
            'npwp'                           => $pegawai->npwp,
            'alamat_lengkap'                 => $pegawai->alamat_lengkap,
            'gaji_pokok'                     => (int) $pegawai->gaji_pokok,
            'tunjangan_fungsional'           => (int) $pegawai->tunjangan_fungsional,
            'tunjangan_profesi'              => (int) $pegawai->tunjangan_profesi,
            'tunjangan_jabatan_struktural'   => (int) $pegawai->tunjangan_jabatan_struktural,
            'tunjangan_dosen_tugas_tambahan' => (int) $pegawai->tunjangan_dosen_tugas_tambahan,
            'tunjangan_kinerja'              => (int) $pegawai->tunjangan_kinerja,
            'total_penghasilan'              => (int) $pegawai->total_penghasilan,
        ];
    }
}
