<?php

namespace Tests\Feature;

use App\Models\Muzakki;
use App\Models\Pegawai;
use App\Models\User;
use Database\Seeders\PegawaiExcelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PegawaiLookupTest extends TestCase
{
    use RefreshDatabase;

    public function test_pegawai_lookup_requires_exact_nip_and_tanggal_lahir_match(): void
    {
        Pegawai::create([
            'nip'                            => '198811222021211003',
            'nik'                            => '3278022211880007',
            'nama'                           => 'Aang Rohyana, S.Pd., M.Pd.',
            'status_kepegawaian'             => 'PPPK',
            'kategori'                       => 'Dosen',
            'fakultas'                       => 'Fakultas Keguruan dan Ilmu Pendidikan (FKIP)',
            'kode_fakultas'                  => 'FKIP',
            'unit_kerja'                     => 'Pendidikan Jasmani',
            'jabatan'                        => 'Lektor',
            'golongan'                       => 'III/C',
            'jenis_kelamin'                  => 'Laki-laki',
            'tempat_lahir'                   => 'Tasikmalaya',
            'tanggal_lahir'                  => '1988-11-22',
            'no_hp'                          => '081312612987',
            'gaji_pokok'                     => 5799100,
            'tunjangan_profesi'              => 4107800,
            'tunjangan_kinerja'              => 4278309,
            'total_penghasilan'              => 14185209,
        ]);

        // Cocok NIP & Tanggal Lahir -> 200
        $this->postJson('/api/public/pegawai/lookup', [
            'nip'           => '198811222021211003',
            'tanggal_lahir' => '1988-11-22',
        ])->assertStatus(200)
            ->assertJsonPath('data.nama', 'Aang Rohyana, S.Pd., M.Pd.')
            ->assertJsonPath('data.gaji_pokok', 5799100)
            ->assertJsonPath('data.tunjangan_profesi', 4107800)
            ->assertJsonPath('data.tunjangan_kinerja', 4278309);

        // NIP benar tapi Tanggal Lahir salah -> 404
        $this->postJson('/api/public/pegawai/lookup', [
            'nip'           => '198811222021211003',
            'tanggal_lahir' => '1990-01-01',
        ])->assertStatus(404);

        // NIP tidak ada -> 404
        $this->postJson('/api/public/pegawai/lookup', [
            'nip'           => '199901012025011999',
            'tanggal_lahir' => '1999-01-01',
        ])->assertStatus(404);
    }

    public function test_pegawai_lookup_matches_nip_birth_prefix_when_tanggal_lahir_is_null(): void
    {
        Pegawai::create([
            'nip'           => '197606162025211033',
            'nama'          => 'Aan Karlan',
            'kategori'      => 'Tendik',
            'tanggal_lahir' => null,
            'gaji_pokok'    => 2625500,
        ]);

        $this->postJson('/api/public/pegawai/lookup', [
            'nip'           => '197606162025211033',
            'tanggal_lahir' => '1976-06-16',
        ])->assertStatus(200)
            ->assertJsonPath('data.nama', 'Aan Karlan')
            ->assertJsonPath('data.gaji_pokok', 2625500);
    }

    public function test_pegawai_excel_seeder_imports_gabungan_idempotently_without_touching_muzakki(): void
    {
        $tmpPath = storage_path('framework/testing_pegawai_' . uniqid() . '.xlsx');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('GABUNGAN');

        $headers = [
            'A' => 'No', 'B' => 'NIP', 'C' => 'Nama', 'D' => 'Status Kepegawaian',
            'E' => 'Kategori', 'F' => 'Fakultas', 'G' => 'Kode Fakultas',
            'H' => 'Unit Kerja / Penempatan', 'I' => 'Jabatan Fungsional (Dosen)',
            'J' => 'Jabatan Sekarang (Dosen)', 'K' => 'Jabatan ASN (Tendik)',
            'L' => 'Pangkat', 'M' => 'Golongan / Ruang', 'P' => 'NIDN',
            'Q' => 'Jenis Kelamin', 'R' => 'Tempat Lahir', 'S' => 'Tanggal Lahir',
            'U' => 'No. HP / Telp', 'V' => 'NPWP', 'W' => 'No. KTP',
            'X' => 'Alamat', 'Y' => 'RT/RW', 'Z' => 'Kelurahan', 'AA' => 'Kecamatan',
            'AB' => 'Kota / Kab.', 'AC' => 'Kode Pos',
            'BC' => 'Gaji Pokok', 'BD' => 'Tunjangan Fungsional',
            'BE' => 'Tunjangan Profesi', 'BF' => 'Tunjangan Jabatan Struktural',
            'BG' => 'Tunjangan Dosen Tugas Tambahan', 'BH' => 'Tunjangan Kinerja (Tukin)',
            'BI' => 'Total Penghasilan', 'BQ' => 'Muzakki',
        ];
        foreach ($headers as $col => $text) {
            $sheet->setCellValue($col . '1', $text);
        }

        // Row 2: ALL CAPS, 18-digit NIP as string, multi-phone, Indonesian text date, Muzakki flag (tetap masuk pegawai saja)
        $sheet->setCellValue('A2', 1);
        $sheet->setCellValueExplicit('B2', '199203162022031001', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('C2', 'BUDI SANTOSO');
        $sheet->setCellValue('D2', 'PNS');
        $sheet->setCellValue('E2', 'Dosen');
        $sheet->setCellValue('G2', 'FT');
        $sheet->setCellValue('H2', 'Informatika');
        $sheet->setCellValue('I2', 'Lektor');
        $sheet->setCellValue('Q2', 'Laki- Laki');
        $sheet->setCellValue('R2', 'Tasikmalaya');
        $sheet->setCellValue('S2', ' 16 Maret 1992');
        $sheet->setCellValue('U2', '081234567890/085299998888');
        $sheet->setCellValueExplicit('W2', '3278011603920001', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('X2', 'Jl. Siliwangi No. 24');
        $sheet->setCellValue('AA2', 'Tawang');
        $sheet->setCellValue('AB2', 'Tasikmalaya');
        $sheet->setCellValue('BC2', 5000000);
        $sheet->setCellValue('BE2', 2000000);
        $sheet->setCellValue('BH2', 3000000);
        $sheet->setCellValue('BI2', 10000000);
        $sheet->setCellValue('BQ2', 'Muzakki');

        (new Xlsx($spreadsheet))->save($tmpPath);

        putenv("PEGAWAI_EXCEL_PATH={$tmpPath}");
        $_ENV['PEGAWAI_EXCEL_PATH'] = $tmpPath;
        try {
            $seeder = new PegawaiExcelSeeder();
            $seeder->run();
            $seeder->run(); // idempoten

            $this->assertSame(1, Pegawai::count());
            $this->assertSame(0, Muzakki::count());

            $p = Pegawai::where('nip', '199203162022031001')->firstOrFail();
            $this->assertSame('Budi Santoso', $p->nama);
            $this->assertSame('Fakultas Teknik', $p->fakultas);
            $this->assertSame('Laki-laki', $p->jenis_kelamin);
            $this->assertSame('1992-03-16', $p->tanggal_lahir?->format('Y-m-d'));
            $this->assertSame('081234567890', $p->no_hp);
            $this->assertSame(10000000, $p->total_penghasilan);
        } finally {
            putenv('PEGAWAI_EXCEL_PATH');
            unset($_ENV['PEGAWAI_EXCEL_PATH']);
            @unlink($tmpPath);
        }
    }

    public function test_admin_can_crud_pegawai_and_lookup_immediately_finds_it(): void
    {
        $admin = User::create([
            'name'     => 'Admin UPZ',
            'email'    => 'admin.pegawai@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => User::ROLE_ADMIN,
        ]);
        $petugas = User::create([
            'name'     => 'Petugas UPZ',
            'email'    => 'petugas.pegawai@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => User::ROLE_PETUGAS,
        ]);

        // Petugas tidak boleh mengakses manajemen data awal pegawai (khusus Admin)
        Sanctum::actingAs($petugas);
        $this->getJson('/api/pegawai')->assertStatus(403);
        $this->postJson('/api/pegawai', [
            'nip'           => '199305102022031005',
            'nama'          => 'Dosen Uji',
            'tanggal_lahir' => '1993-05-10',
        ])->assertStatus(403);

        // Admin menambah data awal pegawai baru
        Sanctum::actingAs($admin);
        $createRes = $this->postJson('/api/pegawai', [
            'nip'                => '199305102022031005',
            'nama'               => 'Dr. Rina Kusuma, M.Pd.',
            'tanggal_lahir'      => '1993-05-10',
            'kategori'           => 'Dosen',
            'status_kepegawaian' => 'PNS',
            'fakultas'           => 'Fakultas Teknik',
            'unit_kerja'         => 'Informatika',
            'jabatan'            => 'Lektor',
            'jenis_kelamin'      => 'Perempuan',
            'gaji_pokok'         => 4500000,
            'tunjangan_kinerja'  => 2500000,
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.nip', '199305102022031005')
            ->assertJsonPath('data.total_penghasilan', 7000000);

        $pegawaiId = $createRes->json('data.id');

        // NIP duplikat ditolak 422
        $this->postJson('/api/pegawai', [
            'nip'           => '199305102022031005',
            'nama'          => 'Duplikat',
            'tanggal_lahir' => '1993-05-10',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['nip']);

        // Daftar pegawai tampil dengan meta statistik
        $this->getJson('/api/pegawai?search=Rina')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total_pegawai', 1)
            ->assertJsonPath('meta.total_dosen', 1);

        // Lookup publik langsung menemukan pegawai yang baru diinput admin
        $this->postJson('/api/public/pegawai/lookup', [
            'nip'           => '199305102022031005',
            'tanggal_lahir' => '1993-05-10',
        ])->assertStatus(200)
            ->assertJsonPath('data.nama', 'Dr. Rina Kusuma, M.Pd.')
            ->assertJsonPath('data.total_penghasilan', 7000000);

        // Update komponen penghasilan menghitung ulang total_penghasilan
        $this->putJson("/api/pegawai/{$pegawaiId}", [
            'nip'                => '199305102022031005',
            'nama'               => 'Dr. Rina Kusuma, M.Pd.',
            'tanggal_lahir'      => '1993-05-10',
            'gaji_pokok'         => 5000000,
            'tunjangan_profesi'  => 3000000,
            'tunjangan_kinerja'  => 2500000,
        ])->assertStatus(200)
            ->assertJsonPath('data.total_penghasilan', 10500000);

        // Hapus data awal pegawai
        $this->deleteJson("/api/pegawai/{$pegawaiId}")->assertStatus(200);
        $this->assertDatabaseMissing('pegawai', ['id' => $pegawaiId]);
    }

    public function test_admin_can_import_pegawai_excel_and_download_template(): void
    {
        $admin = User::create([
            'name'     => 'Admin Import',
            'email'    => 'admin.import@unsil.ac.id',
            'password' => Hash::make('secret123'),
            'role'     => User::ROLE_ADMIN,
        ]);

        Sanctum::actingAs($admin);

        // Unduh template Excel berhasil
        $this->get('/api/pegawai/template')
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Buat file Excel sederhana dan impor via POST /api/pegawai/import
        $tmpPath = storage_path('framework/testing_upload_pegawai_' . uniqid() . '.xlsx');
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'NIP');
        $sheet->setCellValue('B1', 'Nama');
        $sheet->setCellValue('C1', 'Tanggal Lahir');
        $sheet->setCellValue('D1', 'Kategori');
        $sheet->setCellValue('E1', 'Fakultas');
        $sheet->setCellValue('F1', 'Gaji Pokok');

        $sheet->setCellValueExplicit('A2', '198907212020121004', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('B2', 'HENDRA GUNAWAN');
        $sheet->setCellValue('C2', '1989-07-21');
        $sheet->setCellValue('D2', 'Tendik');
        $sheet->setCellValue('E2', 'FT');
        $sheet->setCellValue('F2', 3800000);

        (new Xlsx($spreadsheet))->save($tmpPath);

        try {
            $upload = new UploadedFile(
                $tmpPath,
                'pegawai-baru.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $this->post('/api/pegawai/import', ['file' => $upload], ['Accept' => 'application/json'])
                ->assertStatus(200)
                ->assertJsonPath('summary.created', 1)
                ->assertJsonPath('summary.imported', 1);

            $p = Pegawai::where('nip', '198907212020121004')->firstOrFail();
            $this->assertSame('Hendra Gunawan', $p->nama);
            $this->assertSame(3800000, $p->total_penghasilan);
        } finally {
            @unlink($tmpPath);
        }
    }
}
