<?php

namespace Database\Seeders;

use App\Enums\VisitResult;
use App\Enums\MessageCategory;
use App\Models\ApprovalLog;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\MessageThread;
use App\Models\MessageThreadRead;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockRequest;
use App\Services\ApprovalInboxService;
use App\Services\OrderService;
use App\Services\StockRequestService;
use Illuminate\Support\Facades\DB;
use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\Attendance;
use App\Models\DailyTask;
use App\Models\Outlet;
use App\Models\SalesAreaRotation;
use App\Support\AsmScope;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitPhoto;
use App\Services\TaskMappingService;
use App\Services\VisitService;
use Carbon\CarbonImmutable;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class TrialSeeder extends Seeder
{
    /**
     * Seeder data trial untuk testing dan demo.
     * Jalankan dengan: php artisan db:seed --class=TrialSeeder
     * 
     * PERINGATAN: Tolak berjalan di production.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command->error('TrialSeeder tidak boleh dijalankan di environment production!');
            return;
        }

        $this->command->info('🌱 Mulai seeding data trial...');
        $this->command->newLine();

        // Area HARUS dibuat paling awal karena diperlukan oleh Users
        $this->seedMasterAreas();
        $this->seedMasterUsers();
        $this->seedMasterMessages();
        $this->seedMasterProducts();
        $this->seedMasterAsmRotations();
        $this->seedAsmSalesAccounts(); // Sales untuk ASM (campuran status)
        $this->seedAsmSalesRotations(); // Rotasi sales untuk ASM
        $this->seedTrialSalesUsers(); // sebelum lokasi live supaya Sales trial ikut dapat titik live
        $this->seedMasterLiveLocations();
        $this->seedMasterOutlets();
        $this->seedMasterDailyTasks();
        $this->seedMasterProductSales();
        $this->seedMasterLogisticsReport();

        $this->command->newLine();
        $this->command->info('✅ Seeding data trial selesai!');
    }

    /**
     * Seed data trial untuk halaman List Outlet Master (/master/outlets).
     * Membuat ±60 outlet tersebar di area aktif.
     */
    private function seedMasterOutlets(): void
    {
        $this->command->info('🏪 Seeding data untuk halaman List Outlet Master...');

        // Ambil area aktif
        $areas = Area::where('is_active', true)->get(['id', 'name']);
        if ($areas->isEmpty()) {
            $this->command->warn('⚠️  Area tidak ditemukan, skip seeding outlets');
            return;
        }

        // Fokus ke 3 area utama
        $mojKota = $areas->firstWhere('name', 'Mojokerto Kota');
        $mojKab = $areas->firstWhere('name', 'Mojokerto Kabupaten');
        $jombang = $areas->firstWhere('name', 'Jombang');

        $outlets = [];
        $outletData = [
            // === MOJOKERTO KOTA (20 outlet) ===
            // Dengan koordinat (lat ≈ -7.47, lng ≈ 112.43)
            ['name' => 'Toko Berkah Jaya', 'owner' => 'Pak Hadi', 'phone' => '0821456789', 'address' => 'Jl. Gajah Mada No. 45, Mojokerto', 'area' => $mojKota, 'lat' => -7.4712, 'lng' => 112.4328, 'status' => 'roo', 'orders' => 5],
            ['name' => 'Warung Sumber Rezeki', 'owner' => 'Bu Ani', 'phone' => '0812333445', 'address' => 'Jl. Pahlawan No. 12, Mojokerto', 'area' => $mojKota, 'lat' => -7.4698, 'lng' => 112.4345, 'status' => 'roo', 'orders' => 3],
            ['name' => 'Toko Maju Bersama', 'owner' => 'Pak Bambang', 'phone' => '0858223344', 'address' => 'Jl. Mojopahit No. 78, Mojokerto', 'area' => $mojKota, 'lat' => -7.4725, 'lng' => 112.4312, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Bu Tini', 'owner' => 'Bu Tini', 'phone' => '0813667788', 'address' => 'Jl. RA Kartini No. 23, Mojokerto', 'area' => $mojKota, 'lat' => -7.4689, 'lng' => 112.4356, 'status' => 'roo', 'orders' => 7],
            ['name' => 'Toko Sejahtera', 'owner' => 'Pak Agus', 'phone' => '0821887766', 'address' => 'Jl. Veteran No. 56, Mojokerto', 'area' => $mojKota, 'lat' => -7.4703, 'lng' => 112.4339, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Mini Market Bahagia', 'owner' => 'Bu Siti', 'phone' => '0817556677', 'address' => 'Jl. Diponegoro No. 34, Mojokerto', 'area' => $mojKota, 'lat' => -7.4718, 'lng' => 112.4323, 'status' => 'roo', 'orders' => 4],
            ['name' => 'Toko Rejeki Nomplok', 'owner' => 'Pak Sutrisno', 'phone' => '0859445566', 'address' => 'Jl. Supriadi No. 89, Mojokerto', 'area' => $mojKota, 'lat' => -7.4695, 'lng' => 112.4348, 'status' => 'belum_order', 'orders' => 0],
            ['name' => 'Warung Laris Manis', 'owner' => 'Bu Yuni', 'phone' => '0812998877', 'address' => 'Jl. Trunojoyo No. 67, Mojokerto', 'area' => $mojKota, 'lat' => -7.4708, 'lng' => 112.4334, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Toko Sumber Waras', 'owner' => 'Pak Joko', 'phone' => '0821112233', 'address' => 'Jl. Imam Bonjol No. 45, Mojokerto', 'area' => $mojKota, 'lat' => -7.4682, 'lng' => 112.4362, 'status' => 'roo', 'orders' => 6],
            ['name' => 'Warung Mbok Darmi', 'owner' => 'Bu Darmi', 'phone' => '0813445566', 'address' => 'Jl. Basuki Rahmat No. 12, Mojokerto', 'area' => $mojKota, 'lat' => -7.4715, 'lng' => 112.4318, 'status' => 'belum_order', 'orders' => 0],
            ['name' => 'Toko Cahaya Terang', 'owner' => 'Pak Dwi', 'phone' => '0858778899', 'address' => 'Jl. Ahmad Yani No. 90, Mojokerto', 'area' => $mojKota, 'lat' => -7.4699, 'lng' => 112.4341, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Pak Karso', 'owner' => 'Pak Karso', 'phone' => '0817334455', 'address' => 'Jl. Pemuda No. 56, Mojokerto', 'area' => $mojKota, 'lat' => -7.4722, 'lng' => 112.4315, 'status' => 'roo', 'orders' => 2],
            ['name' => 'Toko Mekar Sari', 'owner' => 'Bu Erna', 'phone' => '0812667788', 'address' => 'Jl. Surabaya No. 34, Mojokerto', 'area' => $mojKota, 'lat' => -7.4691, 'lng' => 112.4352, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Sederhana', 'owner' => 'Bu Wati', 'phone' => '0821554433', 'address' => 'Jl. Proklamasi No. 23, Mojokerto', 'area' => $mojKota, 'lat' => -7.4706, 'lng' => 112.4337, 'status' => 'belum_order', 'orders' => 0],
            ['name' => 'Toko Murah Meriah', 'owner' => 'Pak Heru', 'phone' => '0859221133', 'address' => 'Jl. Merdeka No. 78, Mojokerto', 'area' => $mojKota, 'lat' => -7.4679, 'lng' => 112.4365, 'status' => 'roo', 'orders' => 8],
            // Tanpa koordinat
            ['name' => 'Warung Bu Sumini', 'owner' => 'Bu Sumini', 'phone' => '0813889900', 'address' => 'Jl. Pasar Baru No. 15, Mojokerto', 'area' => $mojKota, 'lat' => null, 'lng' => null, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Toko Harapan Jaya', 'owner' => 'Pak Surya', 'phone' => '0817443322', 'address' => 'Jl. Sentral No. 29, Mojokerto', 'area' => $mojKota, 'lat' => null, 'lng' => null, 'status' => 'belum_order', 'orders' => 0],
            ['name' => 'Warung Ijo Royo-Royo', 'owner' => 'Bu Tutik', 'phone' => '0812556644', 'address' => 'Jl. Flamboyan No. 67, Mojokerto', 'area' => $mojKota, 'lat' => null, 'lng' => null, 'status' => 'roo', 'orders' => 3],
            ['name' => 'Toko Terang Bulan', 'owner' => 'Pak Adi', 'phone' => '0821998822', 'address' => 'Jl. Melati No. 45, Mojokerto', 'area' => $mojKota, 'lat' => -7.4716, 'lng' => 112.4327, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Nasi Bu Tum', 'owner' => 'Bu Tuminah', 'phone' => '0858667755', 'address' => 'Jl. Anggrek No. 12, Mojokerto', 'area' => $mojKota, 'lat' => -7.4688, 'lng' => 112.4358, 'status' => 'roo', 'orders' => 4],

            // === MOJOKERTO KABUPATEN (20 outlet) ===
            ['name' => 'Toko Sumber Makmur', 'owner' => 'Pak Dono', 'phone' => '0821334455', 'address' => 'Jl. Raya Sooko No. 123, Sooko, Mojokerto', 'area' => $mojKab, 'lat' => -7.5102, 'lng' => 112.4512, 'status' => 'roo', 'orders' => 5],
            ['name' => 'Warung Pak Hasan', 'owner' => 'Pak Hasan', 'phone' => '0812556688', 'address' => 'Jl. Raya Pungging No. 45, Pungging, Mojokerto', 'area' => $mojKab, 'lat' => -7.4312, 'lng' => 112.3789, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Toko Berkah Purnomo', 'owner' => 'Pak Purnomo', 'phone' => '0858778822', 'address' => 'Jl. Raya Puri No. 89, Puri, Mojokerto', 'area' => $mojKab, 'lat' => -7.5423, 'lng' => 112.4867, 'status' => 'roo', 'orders' => 3],
            ['name' => 'Warung Bu Marni', 'owner' => 'Bu Marni', 'phone' => '0813992211', 'address' => 'Jl. Raya Trawas No. 67, Trawas, Mojokerto', 'area' => $mojKab, 'lat' => -7.6145, 'lng' => 112.5389, 'status' => 'belum_order', 'orders' => 0],
            ['name' => 'Toko Mitra Sejahtera', 'owner' => 'Pak Wahyu', 'phone' => '0817443366', 'address' => 'Jl. Raya Mojosari No. 34, Mojosari, Mojokerto', 'area' => $mojKab, 'lat' => -7.4712, 'lng' => 112.5278, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Kopi Pak Gendut', 'owner' => 'Pak Gendut', 'phone' => '0821887744', 'address' => 'Jl. Raya Pacet No. 56, Pacet, Mojokerto', 'area' => $mojKab, 'lat' => -7.6378, 'lng' => 112.5612, 'status' => 'roo', 'orders' => 6],
            ['name' => 'Toko Rejeki Lancar', 'owner' => 'Bu Sri', 'phone' => '0812221133', 'address' => 'Jl. Raya Ngoro No. 78, Ngoro, Mojokerto', 'area' => $mojKab, 'lat' => -7.6889, 'lng' => 112.2567, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Pak Toha', 'owner' => 'Pak Toha', 'phone' => '0858554477', 'address' => 'Jl. Raya Kutorejo No. 12, Kutorejo, Mojokerto', 'area' => $mojKab, 'lat' => -7.5567, 'lng' => 112.4123, 'status' => 'belum_order', 'orders' => 0],
            ['name' => 'Toko Sari Murni', 'owner' => 'Bu Lia', 'phone' => '0813667799', 'address' => 'Jl. Raya Dawar Blandong No. 90, Mojokerto', 'area' => $mojKab, 'lat' => -7.4978, 'lng' => 112.4689, 'status' => 'roo', 'orders' => 4],
            ['name' => 'Warung Bu Atik', 'owner' => 'Bu Atik', 'phone' => '0817998866', 'address' => 'Jl. Raya Jatirej new No. 45, Jetis, Mojokerto', 'area' => $mojKab, 'lat' => -7.5234, 'lng' => 112.3678, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Toko Cahaya Mulia', 'owner' => 'Pak Sutejo', 'phone' => '0821445577', 'address' => 'Jl. Raya Bangsal No. 23, Bangsal, Mojokerto', 'area' => $mojKab, 'lat' => -7.5901, 'lng' => 112.5901, 'status' => 'roo', 'orders' => 2],
            ['name' => 'Warung Sedap Malam', 'owner' => 'Bu Yanti', 'phone' => '0812334499', 'address' => 'Jl. Raya Gondang No. 67, Gondang, Mojokerto', 'area' => $mojKab, 'lat' => -7.4567, 'lng' => 112.3123, 'status' => 'belum_order', 'orders' => 0],
            // Tanpa koordinat
            ['name' => 'Toko Laris Jaya', 'owner' => 'Pak Rudi', 'phone' => '0859223344', 'address' => 'Jl. Raya Dlanggu No. 34, Dlanggu, Mojokerto', 'area' => $mojKab, 'lat' => null, 'lng' => null, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Bu Parti', 'owner' => 'Bu Parti', 'phone' => '0813889922', 'address' => 'Jl. Raya Kemlagi No. 56, Kemlagi, Mojokerto', 'area' => $mojKab, 'lat' => null, 'lng' => null, 'status' => 'roo', 'orders' => 3],
            ['name' => 'Toko Mitra Usaha', 'owner' => 'Pak Eko', 'phone' => '0817556688', 'address' => 'Jl. Raya Gedeg No. 12, Gedeg, Mojokerto', 'area' => $mojKab, 'lat' => null, 'lng' => null, 'status' => 'belum_order', 'orders' => 0],
            ['name' => 'Warung Bintang Lima', 'owner' => 'Bu Rita', 'phone' => '0821112299', 'address' => 'Jl. Raya Mojoanyar No. 78, Mojoanyar, Mojokerto', 'area' => $mojKab, 'lat' => -7.5812, 'lng' => 112.4967, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Toko Surya Kencana', 'owner' => 'Pak Handoko', 'phone' => '0858667722', 'address' => 'Jl. Raya Jatirejo No. 90, Jatirejo, Mojokerto', 'area' => $mojKab, 'lat' => -7.5134, 'lng' => 112.3845, 'status' => 'roo', 'orders' => 7],
            ['name' => 'Warung Bu Dewi', 'owner' => 'Bu Dewi', 'phone' => '0812775544', 'address' => 'Jl. Raya Mojotengah No. 23, Mojokerto', 'area' => $mojKab, 'lat' => -7.4989, 'lng' => 112.4723, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Toko Global Jaya Abadi Sentosa Makmur', 'owner' => 'Pak Budiono', 'phone' => '0821998833', 'address' => 'Jl. Raya Lengkong No. 45, Lengkong, Mojokerto', 'area' => $mojKab, 'lat' => -7.5456, 'lng' => 112.4234, 'status' => 'roo', 'orders' => 5],
            ['name' => 'Warung Pak Karto', 'owner' => 'Pak Karto', 'phone' => '0859445522', 'address' => 'Jl. Raya Pagerwojo No. 56, Pagerwojo, Mojokerto', 'area' => $mojKab, 'lat' => -7.6234, 'lng' => 112.5456, 'status' => 'belum_order', 'orders' => 0],

            // === JOMBANG (20 outlet) ===
            ['name' => 'Toko Maju Mapan', 'owner' => 'Pak Supri', 'phone' => '0821556677', 'address' => 'Jl. KH Wahid Hasyim No. 34, Jombang', 'area' => $jombang, 'lat' => -7.5478, 'lng' => 112.2345, 'status' => 'roo', 'orders' => 4],
            ['name' => 'Warung Bu Jamilah', 'owner' => 'Bu Jamilah', 'phone' => '0812889944', 'address' => 'Jl. Hasyim Asyari No. 67, Jombang', 'area' => $jombang, 'lat' => -7.5523, 'lng' => 112.2298, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Toko Berkah Ramadhan', 'owner' => 'Pak Ramadan', 'phone' => '0858223311', 'address' => 'Jl. Gus Dur No. 12, Jombang', 'area' => $jombang, 'lat' => -7.5501, 'lng' => 112.2323, 'status' => 'roo', 'orders' => 6],
            ['name' => 'Warung Pak Suyono', 'owner' => 'Pak Suyono', 'phone' => '0813445599', 'address' => 'Jl. Urip Sumoharjo No. 45, Jombang', 'area' => $jombang, 'lat' => -7.5489, 'lng' => 112.2367, 'status' => 'belum_order', 'orders' => 0],
            ['name' => 'Toko Sejahtera Abadi', 'owner' => 'Bu Nurlaela', 'phone' => '0817778822', 'address' => 'Jl. Merdeka No. 89, Jombang', 'area' => $jombang, 'lat' => -7.5512, 'lng' => 112.2311, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Bu Sumiyati', 'owner' => 'Bu Sumiyati', 'phone' => '0821994466', 'address' => 'Jl. Veteran No. 23, Jombang', 'area' => $jombang, 'lat' => -7.5534, 'lng' => 112.2287, 'status' => 'roo', 'orders' => 3],
            ['name' => 'Toko Rejeki Nomplok', 'owner' => 'Pak Haryanto', 'phone' => '0812667733', 'address' => 'Jl. Pahlawan No. 56, Jombang', 'area' => $jombang, 'lat' => -7.5456, 'lng' => 112.2378, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Pak Dullah', 'owner' => 'Pak Dullah', 'phone' => '0858554488', 'address' => 'Jl. Diponegoro No. 78, Jombang', 'area' => $jombang, 'lat' => -7.5523, 'lng' => 112.2334, 'status' => 'belum_order', 'orders' => 0],
            ['name' => 'Toko Sumber Rejeki', 'owner' => 'Bu Fatimah', 'phone' => '0813992255', 'address' => 'Jl. Trunojoyo No. 12, Jombang', 'area' => $jombang, 'lat' => -7.5490, 'lng' => 112.2356, 'status' => 'roo', 'orders' => 5],
            ['name' => 'Warung Tepi Sawah', 'owner' => 'Pak Supardi', 'phone' => '0817443399', 'address' => 'Jl. Pemuda No. 34, Jombang', 'area' => $jombang, 'lat' => -7.5567, 'lng' => 112.2278, 'status' => 'noo', 'orders' => 1],
            // Tanpa koordinat
            ['name' => 'Toko Mitra Bahagia', 'owner' => 'Pak Sakir', 'phone' => '0821336622', 'address' => 'Jl. Panglima Sudirman No. 90, Jombang', 'area' => $jombang, 'lat' => null, 'lng' => null, 'status' => 'roo', 'orders' => 2],
            ['name' => 'Warung Bu Poniyem', 'owner' => 'Bu Poniyem', 'phone' => '0812558844', 'address' => 'Jl. Ahmad Yani No. 23, Jombang', 'area' => $jombang, 'lat' => null, 'lng' => null, 'status' => 'belum_order', 'orders' => 0],
            ['name' => 'Toko Cahaya Surya', 'owner' => 'Pak Didik', 'phone' => '0859221177', 'address' => 'Jl. Pattimura No. 67, Jombang', 'area' => $jombang, 'lat' => null, 'lng' => null, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Bu Sumiarsih', 'owner' => 'Bu Sumiarsih', 'phone' => '0858663311', 'address' => 'Jl. Supriadi No. 45, Jombang', 'area' => $jombang, 'lat' => -7.5478, 'lng' => 112.2389, 'status' => 'roo', 'orders' => 4],
            ['name' => 'Toko Laris Manis', 'owner' => 'Pak Basuki', 'phone' => '0813775599', 'address' => 'Jl. Imam Bonjol No. 12, Jombang', 'area' => $jombang, 'lat' => -7.5545, 'lng' => 112.2301, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Pak Jono', 'owner' => 'Pak Jono', 'phone' => '0817992244', 'address' => 'Jl. Proklamasi No. 78, Jombang', 'area' => $jombang, 'lat' => -7.5501, 'lng' => 112.2345, 'status' => 'belum_order', 'orders' => 0],
            ['name' => 'Toko Terang Jaya', 'owner' => 'Bu Endah', 'phone' => '0821448811', 'address' => 'Jl. Basuki Rahmat No. 56, Jombang', 'area' => $jombang, 'lat' => -7.5512, 'lng' => 112.2323, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Bu Kartini', 'owner' => 'Bu Kartini', 'phone' => '0812992266', 'address' => 'Jl. RA Kartini No. 34, Jombang', 'area' => $jombang, 'lat' => -7.5489, 'lng' => 112.2367, 'status' => 'roo', 'orders' => 3],
            ['name' => 'Toko Mekar Jaya', 'owner' => 'Pak Sutikno', 'phone' => '0858445577', 'address' => 'Jl. Cut Nyak Dien No. 23, Jombang', 'area' => $jombang, 'lat' => -7.5556, 'lng' => 112.2289, 'status' => 'noo', 'orders' => 1],
            ['name' => 'Warung Pak Minto', 'owner' => 'Pak Minto', 'phone' => '0813662299', 'address' => 'Jl. Dewi Sartika No. 90, Jombang', 'area' => $jombang, 'lat' => -7.5523, 'lng' => 112.2334, 'status' => 'roo', 'orders' => 5],
        ];

        foreach ($outletData as $data) {
            if (!$data['area']) {
                continue; // Skip jika area tidak ditemukan
            }

            // Kunci nama + area (bukan kode): kode OUT-0001 selalu dibuat otomatis oleh model saat
            // creating, jadi kunci kode tidak pernah cocok dan setiap run menambah outlet ganda.
            $outlet = \App\Models\Outlet::updateOrCreate(
                ['name' => $data['name'], 'area_id' => $data['area']->id],
                [
                    'name' => $data['name'],
                    'owner_name' => $data['owner'],
                    'phone' => $data['phone'],
                    'address' => $data['address'],
                    'area_id' => $data['area']->id,
                    'latitude' => $data['lat'],
                    'longitude' => $data['lng'],
                    'order_status' => $data['status'],
                    'order_count' => $data['orders'],
                    'first_order_at' => $data['orders'] > 0 ? now()->subDays(rand(30, 180)) : null,
                    'last_order_at' => $data['orders'] > 0 ? now()->subDays(rand(1, 30)) : null,
                    'is_active' => true,
                    'created_by' => 1, // Master ID
                ]
            );

            $outlets[] = $outlet;
        }

        // Cetak ringkasan
        $this->command->newLine();
        $this->command->table(
            ['Kode', 'Nama Outlet', 'Area', 'Status Order', 'Lokasi'],
            collect($outlets)->take(20)->map(fn ($o) => [
                $o->code,
                strlen($o->name) > 30 ? substr($o->name, 0, 27) . '...' : $o->name,
                $o->area?->name ?? '-',
                $o->order_status_label,
                $o->has_location ? '✓' : '✗',
            ])->toArray()
        );

        $this->command->info('... (' . (count($outlets) - 20) . ' outlet lainnya)');

        $totalCount = count($outlets);
        $nooCount = collect($outlets)->where('order_status', 'noo')->count();
        $rooCount = collect($outlets)->where('order_status', 'roo')->count();
        $belumCount = collect($outlets)->where('order_status', 'belum_order')->count();
        $withLocation = collect($outlets)->filter(fn($o) => $o->has_location)->count();

        $this->command->info("📈 Total: {$totalCount} outlet ({$nooCount} NOO, {$rooCount} ROO, {$belumCount} belum order)");
        $this->command->info("📍 {$withLocation} outlet dengan koordinat, " . ($totalCount - $withLocation) . " tanpa koordinat");
    }

    /**
     * Seed data trial untuk halaman List Area Master (/master/areas).
     * Membuat ±15 area Jawa Timur, 2-3 nonaktif, beberapa tanpa ASM.
     */
    private function seedMasterAreas(): void
    {
        $this->command->info('📍 Seeding data untuk halaman List Area Master...');

        // Data area Jawa Timur
        $areasData = [
            // Area aktif dengan deskripsi
            ['name' => 'Surabaya Pusat', 'description' => 'Wilayah Surabaya bagian pusat dan sekitarnya', 'is_active' => true],
            ['name' => 'Surabaya Timur', 'description' => 'Mencakup Rungkut, Tenggilis, Gubeng', 'is_active' => true],
            ['name' => 'Surabaya Barat', 'description' => 'Mencakup Benowo, Lakarsantri, Sambikerep', 'is_active' => true],
            ['name' => 'Sidoarjo', 'description' => 'Kabupaten Sidoarjo dan sekitarnya', 'is_active' => true],
            ['name' => 'Gresik', 'description' => 'Kabupaten Gresik termasuk Manyar dan Driyorejo', 'is_active' => true],
            ['name' => 'Mojokerto Kota', 'description' => 'Kota Mojokerto', 'is_active' => true],
            ['name' => 'Mojokerto Kabupaten', 'description' => 'Kabupaten Mojokerto', 'is_active' => true],
            ['name' => 'Jombang', 'description' => 'Kabupaten Jombang dan sekitarnya', 'is_active' => true],
            ['name' => 'Malang Kota', 'description' => 'Kota Malang', 'is_active' => true],
            ['name' => 'Malang Kabupaten', 'description' => 'Kabupaten Malang bagian utara', 'is_active' => true],
            ['name' => 'Pasuruan', 'description' => 'Kota dan Kabupaten Pasuruan', 'is_active' => true],
            ['name' => 'Lamongan', 'description' => 'Kabupaten Lamongan', 'is_active' => true],
            
            // Area nonaktif (tidak digunakan lagi)
            ['name' => 'Bojonegoro', 'description' => 'Kabupaten Bojonegoro (sudah tidak dipakai)', 'is_active' => false],
            ['name' => 'Tuban', 'description' => 'Kabupaten Tuban (digabung dengan Lamongan)', 'is_active' => false],
            
            // Area aktif tanpa deskripsi (untuk testing)
            ['name' => 'Bangkalan', 'description' => null, 'is_active' => true],
        ];

        $areas = [];
        foreach ($areasData as $data) {
            $areas[] = Area::updateOrCreate(
                ['name' => $data['name']],
                [
                    'description' => $data['description'],
                    'is_active' => $data['is_active'],
                ]
            );
        }

        // Cetak ringkasan
        $this->command->newLine();
        $this->command->table(
            ['Nama Area', 'Deskripsi', 'Status'],
            collect($areas)->map(fn ($a) => [
                $a->name,
                $a->description ? (strlen($a->description) > 40 ? substr($a->description, 0, 37) . '...' : $a->description) : '-',
                $a->is_active ? 'Aktif' : 'Nonaktif',
            ])->toArray()
        );

        $activeCount = collect($areas)->where('is_active', true)->count();
        $inactiveCount = collect($areas)->where('is_active', false)->count();

        $this->command->info("📈 Total: {$activeCount} area aktif, {$inactiveCount} nonaktif");
    }

    /**
     * Seed data trial untuk halaman List Pengguna Master (/master/users).
     * Membuat akun ASM dan Logistik dengan data yang bervariasi.
     */
    private function seedMasterUsers(): void
    {
        $this->command->info('📊 Seeding data untuk halaman List Pengguna Master...');

        // 1. Ambil area yang sudah dibuat sebelumnya
        $areas = Area::where('is_active', true)->take(3)->get();
        if ($areas->isEmpty()) {
            $this->command->warn('⚠️  Area tidak ditemukan, skip seeding users');
            return;
        }

        // 2. Seed tetap untuk data yang konsisten
        $faker = Faker::create('id_ID');
        $faker->seed(12345);

        // Password sama untuk semua: "password"
        $password = Hash::make('password');

        $users = [];

        // 3. Buat akun ASM (13 akun)
        $asmData = [
            // Aktif dengan data lengkap
            ['username' => 'asm.surabaya', 'name' => 'Budi Santoso', 'nickname' => 'Budi', 'email' => 'budi.santoso@example.com', 'area_id' => $areas[0]->id, 'is_active' => true, 'joined_days_ago' => 730, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'asm.malang', 'name' => 'Siti Nurhaliza', 'nickname' => 'Siti', 'email' => 'siti.nur@example.com', 'area_id' => $areas[1]->id, 'is_active' => true, 'joined_days_ago' => 450, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'asm.sidoarjo', 'name' => 'Ahmad Fauzi', 'nickname' => 'Fauzi', 'email' => 'ahmad.fauzi@example.com', 'area_id' => $areas[2]->id, 'is_active' => true, 'joined_days_ago' => 365, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'asm.gresik', 'name' => 'Dewi Lestari', 'nickname' => 'Dewi', 'email' => 'dewi.lestari@example.com', 'area_id' => $areas[0]->id, 'is_active' => true, 'joined_days_ago' => 180, 'has_nik' => true, 'has_rekening' => true],
            
            // Aktif dengan email dan rekening kosong (cek tampilan "-")
            ['username' => 'asm.pasuruan', 'name' => 'Rudi Hartono', 'nickname' => null, 'email' => null, 'area_id' => $areas[1]->id, 'is_active' => true, 'joined_days_ago' => 90, 'has_nik' => true, 'has_rekening' => false],
            ['username' => 'asm.mojokerto', 'name' => 'Rina Kusuma', 'nickname' => 'Rina', 'email' => null, 'area_id' => $areas[2]->id, 'is_active' => true, 'joined_days_ago' => 60, 'has_nik' => true, 'has_rekening' => false],
            
            // Nama panjang untuk cek tampilan terpotong
            ['username' => 'asm.lamongan', 'name' => 'Muhammad Abdul Rahman Al-Hakim Wijaya Kusuma', 'nickname' => 'Rahman', 'email' => 'rahman.wijaya@example.com', 'area_id' => $areas[0]->id, 'is_active' => true, 'joined_days_ago' => 45, 'has_nik' => true, 'has_rekening' => true],
            
            // Nonaktif
            ['username' => 'asm.jombang', 'name' => 'Eko Prasetyo', 'nickname' => 'Eko', 'email' => 'eko.prasetyo@example.com', 'area_id' => $areas[1]->id, 'is_active' => false, 'joined_days_ago' => 540, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'asm.bojonegoro', 'name' => 'Lina Marlina', 'nickname' => null, 'email' => null, 'area_id' => $areas[2]->id, 'is_active' => false, 'joined_days_ago' => 420, 'has_nik' => true, 'has_rekening' => false],
            ['username' => 'asm.tuban', 'name' => 'Hendra Gunawan', 'nickname' => 'Hendra', 'email' => 'hendra.gunawan@example.com', 'area_id' => $areas[0]->id, 'is_active' => false, 'joined_days_ago' => 300, 'has_nik' => true, 'has_rekening' => true],
            
            // Tambahan untuk mencukupkan paginasi (lebih dari 15 total)
            ['username' => 'asm.bangkalan', 'name' => 'Fajar Ramadhan', 'nickname' => 'Fajar', 'email' => 'fajar.r@example.com', 'area_id' => $areas[2]->id, 'is_active' => true, 'joined_days_ago' => 150, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'asm.sampang', 'name' => 'Dian Puspitasari', 'nickname' => 'Dian', 'email' => 'dian.puspa@example.com', 'area_id' => $areas[1]->id, 'is_active' => true, 'joined_days_ago' => 120, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'asm.pamekasan', 'name' => 'Yudi Setiawan', 'nickname' => 'Yudi', 'email' => 'yudi.setiawan@example.com', 'area_id' => $areas[0]->id, 'is_active' => true, 'joined_days_ago' => 100, 'has_nik' => true, 'has_rekening' => true],
        ];

        foreach ($asmData as $data) {
            $users[] = $this->createUser(User::ROLE_ASM, $data, $password, $faker);
        }

        // 4. Buat akun Logistik (4 akun)
        $logistikData = [
            // Aktif
            ['username' => 'logistik.gudang1', 'name' => 'Bambang Suryanto', 'nickname' => 'Bambang', 'email' => 'bambang.s@example.com', 'area_id' => $areas[0]->id, 'is_active' => true, 'joined_days_ago' => 400, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'logistik.gudang2', 'name' => 'Wati Susilowati', 'nickname' => 'Wati', 'email' => 'wati.susi@example.com', 'area_id' => $areas[1]->id, 'is_active' => true, 'joined_days_ago' => 250, 'has_nik' => true, 'has_rekening' => true],
            ['username' => 'logistik.gudang4', 'name' => 'Slamet Riyadi', 'nickname' => 'Slamet', 'email' => 'slamet.riyadi@example.com', 'area_id' => $areas[0]->id, 'is_active' => true, 'joined_days_ago' => 320, 'has_nik' => true, 'has_rekening' => true],
            
            // Nonaktif dengan email kosong
            ['username' => 'logistik.gudang3', 'name' => 'Agus Widodo', 'nickname' => null, 'email' => null, 'area_id' => $areas[2]->id, 'is_active' => false, 'joined_days_ago' => 180, 'has_nik' => true, 'has_rekening' => false],
        ];

        foreach ($logistikData as $data) {
            $users[] = $this->createUser(User::ROLE_LOGISTIK, $data, $password, $faker);
        }

        // 5. Cetak tabel ringkasan
        $this->printSummaryTable($users);
    }

    /**
     * Seed data uji Message Box Master (/master/messages): 25 percakapan Master–ASM.
     *
     * - Kategori bergiliran, terbuka & selesai, 2–10 pesan bergantian (Master dulu), tersebar 30 hari terakhir.
     * - Sebagian berisi pesan ASM yang belum dibaca Master, sebagian pesan Master yang belum dibaca ASM.
     * - Beberapa lampiran placeholder (PNG & PDF) di disk PRIVATE (MessageAttachment::DISK).
     * - Satu pesan panjang, satu percakapan dengan ASM nonaktif (asm.jombang).
     * - 25 > 10 per halaman, jadi pagination daftar muncul.
     * Aman dijalankan ulang: percakapan dikenali dari subjek + ASM; yang sudah ada dilewati.
     */
    private function seedMasterMessages(): void
    {
        $this->command->info('💬 Seeding data untuk halaman Message Box Master...');

        $master = User::where('role', User::ROLE_MASTER)->orderBy('id')->first();
        $active = User::where('role', User::ROLE_ASM)->operational()->whereNull('deleted_at')
            ->where('username', 'like', 'asm.%')->orderBy('id')->get();
        $inactive = User::withTrashed()->where('username', 'asm.jombang')->first();
        if (! $master || $active->isEmpty()) {
            $this->command->warn('⚠️  Akun Master atau ASM aktif tidak ditemukan, skip seeding Message Box');

            return;
        }

        // [subjek, kategori]
        $subjects = [
            ['Koreksi alamat Toko Sumber Rejeki', MessageCategory::PerubahanData],
            ['Pengajuan sales baru belum lengkap', MessageCategory::ApprovalTertahan],
            ['Revisi laporan kunjungan minggu lalu', MessageCategory::RevisiLaporan],
            ['Jadwal rapat evaluasi area', MessageCategory::Lainnya],
            ['Perubahan nomor WhatsApp pemilik outlet', MessageCategory::PerubahanData],
            ['Outlet baru menunggu persetujuan', MessageCategory::ApprovalTertahan],
            ['Laporan konsinyasi tidak sesuai stok', MessageCategory::RevisiLaporan],
            ['Koordinat outlet Pasar Baru bergeser', MessageCategory::PerubahanData],
            ['Pengajuan stok tambahan tertahan', MessageCategory::ApprovalTertahan],
            ['Revisi omzet harian area', MessageCategory::RevisiLaporan],
            ['Info promo akhir bulan', MessageCategory::Lainnya],
            ['Nama pemilik outlet salah ketik', MessageCategory::PerubahanData],
            ['Akun sales menunggu verifikasi NIK', MessageCategory::ApprovalTertahan],
            ['Foto kunjungan buram, mohon diulang', MessageCategory::RevisiLaporan],
            ['Target kunjungan bulan depan', MessageCategory::Lainnya],
            ['Ganti tipe outlet menjadi grosir', MessageCategory::PerubahanData],
            ['Retur barang rusak belum disetujui', MessageCategory::ApprovalTertahan],
            ['Laporan absensi tanggal merah', MessageCategory::RevisiLaporan],
            ['Pelatihan aplikasi untuk sales baru', MessageCategory::Lainnya],
            ['Outlet tutup permanen, mohon dinonaktifkan', MessageCategory::PerubahanData],
            ['Pembayaran konsinyasi belum tervalidasi', MessageCategory::ApprovalTertahan],
            ['Rekap kunjungan dobel di laporan', MessageCategory::RevisiLaporan],
            ['Evaluasi kinerja area kuartal ini', MessageCategory::Lainnya],
            ['Rincian laporan bulanan lengkap', MessageCategory::RevisiLaporan],
            ['Serah terima area dari ASM lama', MessageCategory::Lainnya],
        ];
        $lines = [
            'master' => [
                'Mohon dicek kembali datanya ya.',
                "Terima kasih, sudah kami terima.\nMohon lengkapi sebelum hari Jumat.",
                'Baik, kami tunggu revisinya.',
                'Sudah kami perbarui di sistem.',
                'Bisa dikirim foto pendukungnya?',
                'Oke, percakapan ini kami tandai selesai setelah datanya masuk.',
            ],
            'asm' => [
                "Siap, saya cek ke lapangan dulu.\nNanti saya kabari hasilnya.",
                'Sudah saya perbaiki, mohon dicek.',
                'Datanya sudah sesuai dengan kondisi toko.',
                'Baik, terima kasih.',
                'Fotonya saya lampirkan ya.',
                'Mohon maaf terlambat, sales sedang di luar kota.',
            ],
        ];
        $longMessage = implode("\n\n", [
            'Berikut rincian laporan bulanan area yang diminta:',
            '1. Kunjungan: 312 kunjungan terjadwal, 287 selesai, 25 terlewat karena hujan deras di minggu ketiga dan dua sales cuti sakit. Kunjungan terlewat sudah dijadwalkan ulang di minggu berikutnya.',
            '2. Order: 154 order terverifikasi dengan total omzet Rp 186.450.000. Ada 6 order yang ditolak karena harga tidak sesuai daftar terbaru; sudah saya minta sales menginput ulang dengan harga yang benar.',
            '3. Outlet: 18 outlet baru (NOO), 3 outlet tutup permanen, dan 7 outlet pindah alamat. Data koordinat outlet yang pindah sudah diperbarui oleh sales di aplikasi.',
            '4. Konsinyasi: 42 dokumen titip, 35 lapor terjual, 4 retur barang rusak. Pembayaran konsinyasi dari 5 outlet masih menunggu validasi karena bukti transfer belum jelas.',
            'Kalau ada bagian yang perlu direvisi atau butuh data pendukung tambahan, mohon dikabari. Terima kasih.',
        ]);

        // Lampiran placeholder (sekali saja, dipakai bersama).
        $disk = Storage::disk(MessageAttachment::DISK);
        $imagePath = MessageAttachment::DIR.'/trial/placeholder-foto.png';
        $pdfPath = MessageAttachment::DIR.'/trial/placeholder-dokumen.pdf';
        if (! $disk->exists($imagePath)) {
            $img = imagecreatetruecolor(480, 320);
            imagefill($img, 0, 0, imagecolorallocate($img, 226, 232, 240));
            imagestring($img, 5, 140, 150, 'LAMPIRAN FOTO (TRIAL)', imagecolorallocate($img, 15, 23, 42));
            ob_start();
            imagepng($img);
            $disk->put($imagePath, (string) ob_get_clean());
            imagedestroy($img);
        }
        if (! $disk->exists($pdfPath)) {
            $disk->put($pdfPath, "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
                ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 144]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n"
                ."4 0 obj<</Length 52>>stream\nBT /F1 14 Tf 40 70 Td (Dokumen lampiran trial) Tj ET\nendstream endobj\n"
                ."5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
        }
        $attach = function (Message $message, string $kind) use ($disk, $imagePath, $pdfPath) {
            [$path, $name, $mime] = $kind === 'image'
                ? [$imagePath, 'foto-toko.png', 'image/png']
                : [$pdfPath, 'laporan-pendukung.pdf', 'application/pdf'];
            $message->attachments()->create(['path' => $path, 'original_name' => $name, 'mime' => $mime, 'size' => (int) $disk->size($path)]);
        };

        $now = CarbonImmutable::now('Asia/Jakarta');
        $created = 0;
        $unreadMaster = 0;
        $unreadAsm = 0;

        foreach ($subjects as $i => [$subject, $category]) {
            // Percakapan terakhir: dengan ASM nonaktif.
            $asm = $i === count($subjects) - 1 && $inactive ? $inactive : $active[$i % $active->count()];
            if (MessageThread::query()->where('subject', $subject)->where('asm_id', $asm->id)->exists()) {
                continue;
            }

            // 0: belum dibaca Master (pesan terakhir dari ASM -> jumlah genap); 1: belum dibaca ASM (ganjil).
            $mode = $i % 4;
            $count = 2 + ($i * 3) % 9; // 2–10
            if ($mode === 0 && $count % 2 === 1) {
                $count++;
            } elseif ($mode === 1 && $count % 2 === 0) {
                $count = $count === 10 ? 9 : $count + 1;
            }
            $closed = $i % 3 === 2 && $mode > 1;
            $daysAgo = ($i * 7) % 30; // tersebar 30 hari terakhir

            $start = $now->subDays($daysAgo)->setTime(8 + $i % 9, ($i * 13) % 60);
            $times = collect(range(0, $count - 1))->map(fn (int $n) => $start->addMinutes($n * 95 + ($n % 3) * 20));
            // Tidak boleh di masa depan: geser ke beberapa menit sebelum sekarang, tetap berurutan.
            $times = $times->map(fn (CarbonImmutable $t, int $n) => $t->greaterThan($now) ? $now->subMinutes(($count - $n) * 4) : $t);

            DB::transaction(function () use ($subject, $category, $asm, $master, $times, $count, $closed, $mode, $i, $lines, $longMessage, $attach, &$unreadMaster, &$unreadAsm) {
                $thread = MessageThread::create([
                    'subject' => $subject,
                    'category' => $category,
                    'status' => $closed ? 'closed' : 'open',
                    'created_by' => $master->id,
                    'asm_id' => $asm->id,
                    'last_message_at' => $times->last()->utc(),
                    'closed_by' => $closed ? $master->id : null,
                    'closed_at' => $closed ? $times->last()->addMinutes(30)->utc() : null,
                ]);
                $thread->forceFill(['created_at' => $times->first()->utc(), 'updated_at' => $times->last()->utc()])->save();

                foreach ($times as $n => $at) {
                    $side = $n % 2 === 0 ? 'master' : 'asm';
                    $body = $side === 'asm' && $subject === 'Rincian laporan bulanan lengkap' && $n === 1
                        ? $longMessage
                        : $lines[$side][($n + $i) % count($lines[$side])];
                    $message = new Message(['thread_id' => $thread->id, 'user_id' => $side === 'master' ? $master->id : $asm->id, 'body' => $body]);
                    $message->created_at = $at->utc();
                    $message->updated_at = $at->utc();
                    $message->save();

                    // Lampiran: foto dari ASM & PDF dari Master di sebagian percakapan.
                    if ($i % 5 === 0 && $n === 1) {
                        $attach($message, 'image');
                    }
                    if ($i % 6 === 3 && $n === 0) {
                        $attach($message, 'pdf');
                    }
                }

                $last = $times->last()->utc();
                $beforeLast = $times[$count - 2]->utc();
                MessageThreadRead::updateOrCreate(['thread_id' => $thread->id, 'user_id' => $master->id], ['last_read_at' => $mode === 0 ? $beforeLast : $last]);
                MessageThreadRead::updateOrCreate(['thread_id' => $thread->id, 'user_id' => $asm->id], ['last_read_at' => $mode === 1 ? $beforeLast : $last]);
                $unreadMaster += $mode === 0 ? 1 : 0;
                $unreadAsm += $mode === 1 ? 1 : 0;
            });
            $created++;
        }

        $this->command->info("   {$created} percakapan dibuat ({$unreadMaster} belum dibaca Master, {$unreadAsm} belum dibaca ASM).");
    }

    /**
     * Seed data trial untuk halaman Rotasi Area ASM (/master/asm-rotations).
     *
     * Aman dijalankan ulang (tanpa data ganda, tanpa melanggar "ASM sama + area sama tidak boleh
     * beririsan"):
     * - Rotasi milik akun ASM trial (username asm.* dari seedMasterUsers) dibuat ULANG setiap run
     *   dari jadwal tetap relatif hari ini (rotasi lama mereka dihapus permanen lebih dulu).
     * - ASM lain (mis. akun demo "asm", asm1/asm2 bila ada) TIDAK diubah: bila sudah punya rotasi
     *   berjalan, dibiarkan; bila belum dan punya area akun, dibuatkan satu rotasi berjalan di
     *   area akunnya (hanya bila tidak beririsan dengan rotasinya yang lain).
     *
     * Hasil: rotasi berjalan untuk ASM aktif, satu area dipegang dua ASM hari ini (Surabaya Pusat),
     * satu ASM memegang dua area sekaligus (Rina Kusuma: Mojokerto Kota & Mojokerto Kabupaten),
     * satu rotasi selesai tepat hari ini (masih Berjalan), riwayat selesai 1–6 bulan lalu, rotasi
     * akan datang 1–4 minggu lagi (> 1 halaman), beberapa area tanpa ASM, satu catatan panjang.
     */
    private function seedMasterAsmRotations(): void
    {
        $this->command->info('🔁 Seeding data untuk halaman Rotasi Area ASM...');

        $areas = Area::pluck('id', 'name');
        $asms = User::where('role', User::ROLE_ASM)->where('username', 'like', 'asm.%')->get()->keyBy('username');
        $masterId = User::where('role', User::ROLE_MASTER)->orderBy('id')->value('id');
        $today = CarbonImmutable::now(AsmAreaRotation::TIMEZONE)->startOfDay();
        $d = fn (int $days) => $today->addDays($days)->toDateString();

        $longNote = 'Rotasi pengganti sementara selama ASM sebelumnya cuti panjang. Fokus: penagihan konsinyasi '
            .'yang tertunda di pasar tradisional, pendampingan sales baru, dan pemetaan ulang outlet di wilayah '
            .'perbatasan yang belum punya titik lokasi. Evaluasi bersama Master setiap akhir bulan.';

        // [username, area, mulai (hari dari hari ini), selesai (null = tanpa batas), catatan]
        $plan = [
            // Riwayat selesai (1–6 bulan lalu): dua per ASM aktif, berurutan tanpa beririsan.
            ...collect(['asm.surabaya', 'asm.malang', 'asm.sidoarjo', 'asm.gresik', 'asm.pasuruan', 'asm.mojokerto',
                'asm.lamongan', 'asm.bangkalan', 'asm.sampang', 'asm.pamekasan'])
                ->flatMap(fn (string $u, int $i) => [
                    [$u, ['Jombang', 'Gresik', 'Lamongan', 'Sidoarjo', 'Pasuruan'][$i % 5], -180, -121, null],
                    [$u, ['Malang Kabupaten', 'Bangkalan', 'Surabaya Barat', 'Mojokerto Kabupaten', 'Surabaya Timur'][$i % 5], -120, -31, $i === 0 ? 'Serah terima ke ASM baru setelah evaluasi kuartal.' : null],
                ])->all(),
            // ASM nonaktif: hanya riwayat.
            ['asm.jombang', 'Jombang', -150, -60, 'Akun dinonaktifkan setelah rotasi selesai.'],
            ['asm.bojonegoro', 'Bojonegoro', -170, -90, null],
            ['asm.tuban', 'Tuban', -160, -100, null],

            // Berjalan hari ini.
            ['asm.surabaya', 'Surabaya Pusat', -30, 6, 'Lanjut ke Surabaya Timur minggu depan.'],
            ['asm.bangkalan', 'Surabaya Pusat', -10, null, 'Area padat: dipegang bersama Budi Santoso.'], // satu area, dua ASM
            ['asm.malang', 'Malang Kota', -30, null, null],
            ['asm.sidoarjo', 'Sidoarjo', -30, 13, null],
            ['asm.gresik', 'Gresik', -30, 0, 'Selesai hari ini (masih dihitung Berjalan).'],
            ['asm.pasuruan', 'Pasuruan', -30, null, null],
            ['asm.mojokerto', 'Mojokerto Kota', -30, 20, null],
            ['asm.mojokerto', 'Mojokerto Kabupaten', -15, 20, 'Pegang dua area sekaligus (Mojokerto Kota & Kabupaten).'], // satu ASM, dua area
            ['asm.lamongan', 'Lamongan', -30, null, $longNote],
            ['asm.pamekasan', 'Malang Kabupaten', -30, 27, null],
            ['asm.sampang', 'Jombang', -5, 20, null],

            // Akan datang (1–4 minggu lagi), sesudah rotasi berjalan ASM itu selesai.
            ['asm.surabaya', 'Surabaya Timur', 7, 90, null],
            ['asm.gresik', 'Surabaya Barat', 1, 60, 'Mulai besok (Akan datang).'],
            ['asm.sidoarjo', 'Mojokerto Kabupaten', 14, 120, null],
            ['asm.sampang', 'Jombang', 21, 110, null],
            ['asm.mojokerto', 'Bangkalan', 28, null, null],
        ];

        $trialIds = $asms->pluck('id')->all();
        AsmAreaRotation::withTrashed()->whereIn('asm_id', $trialIds)->forceDelete();

        $created = 0;
        foreach ($plan as [$username, $areaName, $start, $end, $note]) {
            $asm = $asms->get($username);
            $areaId = $areas->get($areaName);
            if (! $asm || ! $areaId) {
                continue;
            }
            AsmAreaRotation::create([
                'asm_id' => $asm->id,
                'area_id' => $areaId,
                'start_date' => $d($start),
                'end_date' => $end === null ? null : $d($end),
                'notes' => $note,
                'created_by' => $masterId,
                'ended_by' => $end !== null && $end < 0 ? $masterId : null,
            ]);
            $created++;
        }

        // ASM lain yang aktif (bukan akun trial): jangan ubah rotasi yang sudah ada.
        $others = User::where('role', User::ROLE_ASM)->operational()->whereNotIn('id', $trialIds)->get(['id', 'username', 'area_id']);
        $kept = 0;
        foreach ($others as $asm) {
            if (AsmAreaRotation::where('asm_id', $asm->id)->running()->exists()) {
                $kept++;

                continue;
            }
            if ($asm->area_id === null
                || AsmAreaRotation::query()->overlappingForAsm($asm->id, $asm->area_id, $d(-30), null)->exists()) {
                continue;
            }
            AsmAreaRotation::create([
                'asm_id' => $asm->id, 'area_id' => $asm->area_id, 'start_date' => $d(-30),
                'notes' => 'Rotasi awal (dibuat TrialSeeder).', 'created_by' => $masterId,
            ]);
            $created++;
        }

        $uncovered = Area::where('is_active', true)->uncoveredToday()->orderBy('name')->pluck('name');
        $this->command->info("📈 {$created} rotasi dibuat, {$kept} rotasi berjalan ASM lain dibiarkan. Total rotasi: "
            .AsmAreaRotation::count().'. Area tanpa ASM hari ini: '.($uncovered->join(', ') ?: '-'));
    }

    /**
     * Akun Sales trial untuk Daily Task: [username, nama, area, username ASM atasan].
     * "sales.nonaktif" dinonaktifkan SETELAH task-nya dibuat (cek tampilan Sales nonaktif).
     */
    private const DAILY_TASK_SALES = [
        ['sales.kota1', 'Andi Saputra', 'Mojokerto Kota', 'asm.mojokerto'],
        ['sales.kota2', 'Bayu Pratama', 'Mojokerto Kota', 'asm.mojokerto'],
        ['sales.kota3', 'Citra Lestari', 'Mojokerto Kota', 'asm.mojokerto'],
        ['sales.nonaktif', 'Hari Susanto', 'Mojokerto Kota', 'asm.mojokerto'],
        ['sales.kab1', 'Dimas Nugroho', 'Mojokerto Kabupaten', 'asm.mojokerto'],
        ['sales.kab2', 'Eka Wulandari', 'Mojokerto Kabupaten', 'asm.mojokerto'],
        ['sales.jombang1', 'Fajar Hidayat', 'Jombang', 'asm.sampang'],
        ['sales.jombang2', 'Gita Permata', 'Jombang', 'asm.sampang'],
    ];

    /**
     * Akun Sales trial (DAILY_TASK_SALES) di bawah ASM trial; dibuat/diaktifkan ulang setiap run.
     *
     * @return \Illuminate\Support\Collection<string, User> keyBy username
     */
    private function seedTrialSalesUsers(): \Illuminate\Support\Collection
    {
        $areas = Area::whereIn('name', ['Mojokerto Kota', 'Mojokerto Kabupaten', 'Jombang'])->pluck('id', 'name');
        $asms = User::where('role', User::ROLE_ASM)->whereIn('username', ['asm.mojokerto', 'asm.sampang'])->get()->keyBy('username');
        if ($areas->count() < 3 || $asms->count() < 2) {
            return collect();
        }

        $password = Hash::make('password');
        $sales = collect(self::DAILY_TASK_SALES)->map(function (array $row) use ($areas, $asms, $password) {
            $user = User::withTrashed()->updateOrCreate(
                ['username' => $row[0]],
                [
                    'name' => $row[1], 'password' => $password, 'role' => User::ROLE_SALES,
                    'area_id' => $areas[$row[2]], 'asm_id' => $asms[$row[3]]->id,
                    'position' => 'Sales', 'joined_at' => now()->subYear(),
                    'is_active' => true, 'approval_status' => User::APPROVAL_APPROVED,
                    'approved_by' => $asms[$row[3]]->id, 'approved_at' => now()->subYear(),
                    'created_by' => $asms[$row[3]]->id,
                ],
            );
            if ($user->trashed()) {
                $user->restore();
            }

            return $user;
        })->keyBy('username');

        return $sales;
    }

    /**
     * Seed data trial untuk halaman Daily Task per Area (/master/daily-tasks).
     *
     * Lewat service yang sudah ada (tidak insert langsung):
     * - TaskMappingService::createMany: ASM membuat task untuk Sales miliknya. Aturan service dipakai
     *   apa adanya: task hanya dibuat pada hari ketika ASM memegang area Sales (rotasi dari
     *   seedMasterAsmRotations), jadi Jombang & Mojokerto Kabupaten baru punya task sejak ASM-nya mulai.
     * - VisitService::checkIn + finish: kunjungan selesai dengan foto placeholder (disk privat),
     *   koordinat, sebagian di luar radius / outlet tanpa titik.
     * Waktu "dimundurkan" per hari dengan Carbon::setTestNow supaya aturan "tanggal >= hari ini" dan
     * jam server tetap dipakai service.
     *
     * Hasil: 30 hari terakhir (tanpa Minggu) + hari ini; campuran selesai, terlewat, berjalan dan
     * belum dikerjakan hari ini; > 15 task hari ini (paginasi) dan ratusan task di rentang beberapa hari.
     * Aman dijalankan ulang: task, kunjungan & foto milik Sales trial dihapus lalu dibuat ulang.
     */
    private function seedMasterDailyTasks(): void
    {
        $this->command->info('🗓️  Seeding data untuk halaman Daily Task per Area...');

        $areas = Area::whereIn('name', ['Mojokerto Kota', 'Mojokerto Kabupaten', 'Jombang'])->pluck('id', 'name');
        $asms = User::where('role', User::ROLE_ASM)->whereIn('username', ['asm.mojokerto', 'asm.sampang'])->get()->keyBy('username');
        if ($areas->count() < 3 || $asms->count() < 2) {
            $this->command->warn('⚠️  Area/ASM trial tidak lengkap, skip seeding daily task');

            return;
        }

        // 1. Akun Sales trial (dibuat seedTrialSalesUsers, aktif supaya bisa diberi task oleh service).
        $sales = $this->seedTrialSalesUsers();

        // 2. Bersihkan data lama Sales trial (kunjungan + foto di disk, lalu task).
        $disk = Storage::disk(VisitService::disk());
        $visitIds = Visit::whereIn('user_id', $sales->pluck('id'))->pluck('id');
        $disk->delete(array_filter(array_merge(
            Visit::whereIn('id', $visitIds)->pluck('check_in_photo_path')->all(),
            VisitPhoto::whereIn('visit_id', $visitIds)->pluck('path')->all(),
        )));
        VisitPhoto::whereIn('visit_id', $visitIds)->delete();
        Visit::whereIn('id', $visitIds)->delete();
        DailyTask::whereIn('sales_id', $sales->pluck('id'))->delete();

        // 3. Foto placeholder (JPEG kecil) yang diunggah ulang di setiap check-in.
        $photoPath = $this->placeholderPhoto();

        $mapping = app(TaskMappingService::class);
        $visits = app(VisitService::class);
        $realNow = CarbonImmutable::now(AsmAreaRotation::TIMEZONE);
        $today = $realNow->startOfDay();
        $outlets = Outlet::query()->active()->whereIn('area_id', $areas->values())->orderBy('id')
            ->get(['id', 'name', 'area_id', 'latitude', 'longitude'])->groupBy('area_id');
        $notes = [null, 'Tawarkan promo bulan ini.', null, 'Cek stok rak depan.', 'Tagih nota sebelumnya.', null];
        $results = [VisitResult::AdaOrder, VisitResult::TidakOrder, VisitResult::AdaOrder, VisitResult::TokoTutup, VisitResult::PemilikTidakAda, VisitResult::AdaOrder];
        $allowOutside = config('visits.allow_outside_radius');
        config(['visits.allow_outside_radius' => true]); // sebagian check-in sengaja di luar radius
        $presentToday = Attendance::whereIn('user_id', $sales->pluck('id'))->where('date', $today->toDateString())
            ->whereNotNull('check_in_at')->pluck('user_id');
        $count = ['tasks' => 0, 'done' => 0, 'running' => 0, 'outside' => 0, 'skipped' => 0];

        try {
            foreach (range(-30, 0) as $offset) {
                $day = $today->addDays($offset);
                if ($day->isSunday()) {
                    continue;
                }
                $isToday = $offset === 0;

                foreach ($sales->values() as $s => $user) {
                    $areaOutlets = $outlets->get($user->area_id, collect());
                    if ($areaOutlets->isEmpty()) {
                        continue;
                    }

                    // ASM membuat task pada pagi hari itu (WIB).
                    $this->travel($day->setTime(6, 30));
                    $take = $isToday ? 5 : 3;
                    $start = ($s * 3 + $offset + 31) % $areaOutlets->count();
                    $picked = $areaOutlets->slice($start)->concat($areaOutlets)->unique('id')->take($take);
                    $asm = $asms->firstWhere('id', $user->asm_id);
                    try {
                        $mapping->createMany($asm, $user, Carbon::parse($day->toDateString()), $picked->pluck('id')->all(), $notes[($s + $offset + 30) % count($notes)]);
                    } catch (ValidationException) {
                        $count['skipped']++; // ASM belum memegang area Sales pada hari itu

                        continue;
                    }

                    $tasks = DailyTask::forSales($user->id)->onDate($day->toDateString())->orderBy('sequence')->get();
                    $count['tasks'] += $tasks->count();

                    foreach ($tasks as $i => $task) {
                        $seed = crc32($day->toDateString().'|'.$user->username.'|'.$task->sequence);
                        // Lalu: ±70% selesai, sisanya terlewat. Hari ini: 2 selesai, 1 berjalan (sebagian Sales), sisanya belum.
                        // Kunjungan hari ini dibuat >= 70 menit lalu (selesai sebelum titik "lokasi live"
                        // dari seedMasterLiveLocations, 1–60 menit lalu), dan hanya bila masih di hari ini.
                        // Sales tanpa absen hari ini (mis. "tanpa lokasi" di Sharelive) tidak berkunjung hari ini.
                        $todayVisits = $isToday && $realNow->subMinutes(250)->isSameDay($realNow) && $presentToday->contains($user->id);
                        $finish = $isToday ? $todayVisits && $i < 2 : $seed % 10 < 7;
                        $running = $todayVisits && $i === 2 && $s % 2 === 0;
                        if (! $finish && ! $running) {
                            continue;
                        }

                        $checkInAt = $isToday
                            ? $realNow->subMinutes(250 - $i * 60)
                            : $day->setTime(8, 30)->addMinutes($i * 70 + $seed % 20);
                        $outside = $seed % 6 === 0;
                        [$lat, $lng] = $this->checkInPoint($task->outlet_id, $areaOutlets, $outside, $seed);

                        $this->travel($checkInAt);
                        $visit = $visits->checkIn($user, $task->outlet()->first(), $lat, $lng, 8 + $seed % 18,
                            new UploadedFile($photoPath, 'check-in.jpg', 'image/jpeg', null, true));
                        $count['outside'] += $visit->outside_radius ? 1 : 0;

                        if ($running) {
                            $count['running']++;

                            continue;
                        }

                        $this->travel($checkInAt->addMinutes(15 + $seed % 25));
                        $result = $results[$seed % count($results)];
                        $extra = $seed % 3 === 0 ? [new UploadedFile($photoPath, 'rak.jpg', 'image/jpeg', null, true)] : [];
                        $visits->finish($visit, $result, $result === VisitResult::TokoTutup ? 'Toko tutup, pemilik ke pasar.' : null, $extra, $lat, $lng);
                        $count['done']++;
                    }
                }
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
            config(['visits.allow_outside_radius' => $allowOutside]);
            @unlink($photoPath);
        }

        // 4. Satu Sales nonaktif (riwayat task-nya tetap tampil).
        $sales['sales.nonaktif']->update(['is_active' => false]);

        $todayCount = DailyTask::whereIn('sales_id', $sales->pluck('id'))->onDate($today->toDateString())->count();
        $missed = DailyTask::whereIn('sales_id', $sales->pluck('id'))->progress(DailyTask::PROGRESS_MISSED)->count();
        $this->command->info("📈 {$count['tasks']} task untuk {$sales->count()} Sales ({$todayCount} hari ini), "
            ."{$count['done']} selesai ({$count['outside']} check-in di luar radius), {$count['running']} berjalan, "
            ."{$missed} terlewat. {$count['skipped']} hari×Sales dilewati karena ASM belum memegang area.");
    }

    // ------------------------------------------------------------------
    // Produk Master (/master/products)
    // ------------------------------------------------------------------

    /** Penanda catatan order trial (dipakai untuk membersihkan saat dijalankan ulang). */
    public const PRODUCT_SALES_MARKER = '[trial] penjualan produk';

    /**
     * SKU trial: [kode, nama, kategori, satuan, isi, harga, min stok, profil penjualan, stok akhir per area].
     * Profil (periode 30 hari terakhir vs 30 hari sebelumnya): naik, turun, stabil, baru (baru laku periode
     * ini), mati (tidak pernah terjual), lama (laku dulu lalu dinonaktifkan), pending / ditolak (belum disetujui).
     * Stok akhir < min stok = tampil merah (menipis); 0 = habis.
     */
    private const TRIAL_PRODUCTS = [
        ['TRX-001', 'Air Mineral 600 ml', 'Minuman', 'dus', 24, 48000, 10, 'naik', 40],
        ['TRX-002', 'Air Mineral 1500 ml', 'Minuman', 'dus', 12, 52000, 10, 'stabil', 35],
        ['TRX-003', 'Teh Botol 350 ml', 'Minuman', 'dus', 24, 72000, 8, 'turun', 30],
        ['TRX-004', 'Kopi Susu Kaleng 240 ml', 'Minuman', 'dus', 24, 120000, 6, 'naik', 4],
        ['TRX-005', 'Susu UHT Coklat 200 ml', 'Minuman', 'karton', 36, 135000, 6, 'baru', 25],
        ['TRX-006', 'Mie Goreng Instan', 'Makanan', 'dus', 40, 115000, 10, 'naik', 50],
        ['TRX-007', 'Mie Kuah Ayam Bawang', 'Makanan', 'dus', 40, 110000, 10, 'turun', 45],
        ['TRX-008', 'Kecap Manis 600 ml', 'Bumbu', 'botol', 1, 24000, 12, 'stabil', 8],
        ['TRX-009', 'Saus Sambal 340 ml', 'Bumbu', 'botol', 1, 15000, 12, 'turun', 30],
        ['TRX-010', 'Minyak Goreng 1 L', 'Sembako', 'pcs', 1, 19000, 20, 'naik', 60],
        ['TRX-011', 'Gula Pasir 1 kg', 'Sembako', 'pak', 1, 17500, 20, 'stabil', 0],
        ['TRX-012', 'Beras Premium 5 kg', 'Sembako', 'pak', 1, 78000, 5, 'baru', 15],
        ['TRX-013', 'Biskuit Kelapa', 'Makanan Ringan', 'dus', 20, 64000, 5, 'stabil', 20],
        ['TRX-014', 'Wafer Coklat', 'Makanan Ringan', 'renteng', 10, 9000, 10, 'naik', 40],
        ['TRX-015', 'Keripik Singkong Balado', 'Makanan Ringan', 'pak', 10, 25000, 5, 'turun', 3],
        ['TRX-016', 'Kacang Atom', 'Makanan Ringan', 'renteng', 10, 11000, 5, 'mati', 20],
        ['TRX-017', 'Sabun Mandi Batang', 'Perawatan Diri', 'dus', 72, 180000, 4, 'stabil', 12],
        ['TRX-018', 'Sampo Sachet', 'Perawatan Diri', 'renteng', 12, 6000, 10, 'mati', 25],
        ['TRX-019', 'Deterjen Bubuk 800 g', 'Kebersihan', 'pak', 1, 21000, 10, 'naik', 30],
        ['TRX-020', 'Pasta Gigi 190 g', 'Perawatan Diri', 'pcs', 1, 14000, 10, 'baru', 6],
        ['TRX-021', 'Tisu Wajah 250 lembar', 'Kebersihan', 'pak', 1, 16000, 8, 'lama', 10],
        ['TRX-022', 'Kopi Bubuk Sachet', 'Minuman', 'renteng', 10, 13000, 10, 'lama', 0],
        ['TRX-023', 'Jus Jambu 250 ml', 'Minuman', 'dus', 24, 66000, 6, 'pending', 0],
        ['TRX-024', 'Permen Jahe', 'Makanan Ringan', 'pak', 50, 8000, 5, 'ditolak', 0],
    ];

    /** Bobot penjualan [30 hari sebelumnya, 30 hari terakhir] per profil. */
    private const SALES_WEIGHT = [
        'naik' => [1, 3], 'turun' => [3, 1], 'stabil' => [2, 2], 'baru' => [0, 2],
        'lama' => [2, 0], 'mati' => [0, 0], 'pending' => [0, 0], 'ditolak' => [0, 0],
    ];

    /**
     * SKU trial lewat alur klien: dibuat Logistik (pending), diputuskan Master lewat
     * ApprovalInboxService (product_sku). Aman dijalankan ulang (kunci = kode SKU; SKU yang sudah
     * diputuskan tidak diputuskan ulang). Stok & penjualan diisi seedMasterProductSales().
     */
    private function seedMasterProducts(): void
    {
        $this->command->info('📦 Seeding SKU untuk halaman Produk Master...');

        $logistik = User::where('username', 'logistik.gudang1')->first();
        $master = User::where('role', User::ROLE_MASTER)->orderBy('id')->first();
        if (! $logistik || ! $master) {
            $this->command->warn('⚠️  User Logistik/Master tidak ditemukan, skip seeding produk');

            return;
        }

        $this->travel(CarbonImmutable::now('Asia/Jakarta')->subDays(62)->setTime(9, 0));
        $approvals = app(ApprovalInboxService::class);
        $made = 0;

        foreach (self::TRIAL_PRODUCTS as [$sku, $name, $category, $unit, $content, $price, $min, $profile]) {
            $product = Product::withTrashed()->firstOrNew(['sku' => $sku]);
            $isNew = ! $product->exists;
            $product->fill([
                'name' => $name, 'category' => $category, 'unit' => $unit, 'unit_content' => $content,
                'selling_price' => $price, 'min_stock' => $min, 'description' => "Isi {$content} per {$unit}.",
                'is_active' => true,
            ]);
            if ($isNew) {
                $product->fill(['approval_status' => 'pending', 'created_by' => $logistik->id]);
                $made++;
            }
            $product->save();
            if ($product->trashed()) {
                $product->restore();
            }

            if ($product->approval_status->value === 'pending' && $profile !== 'pending') {
                $profile === 'ditolak'
                    ? $approvals->decide('product_sku', $product->id, $master, 'rejected', 'Foto & barcode belum dilampirkan.')
                    : $approvals->decide('product_sku', $product->id, $master, 'approved');
            }
        }

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $this->command->info('   ✓ '.count(self::TRIAL_PRODUCTS)." SKU trial ({$made} baru).");
    }

    /**
     * Stok & penjualan SKU trial (60 hari terakhir), semuanya lewat service:
     * - Stok masuk: StockRequestService::submitInput (Logistik) -> Approval Master -> StockService.
     * - Order: OrderService::create oleh Sales trial (outlet di areanya) -> verify oleh ASM-nya
     *   (stok terpotong lewat StockService). Sebagian order dibiarkan menunggu, ditolak, dibatalkan.
     * Jam server dimundurkan per hari (travel) supaya order_date & tanggal mutasi sesuai.
     * Stok awal = rencana penjualan + stok akhir yang diinginkan, jadi saldo tidak pernah minus.
     * Aman dijalankan ulang: order trial (catatan PRODUCT_SALES_MARKER), mutasi, saldo, dan pengajuan
     * stok SKU trial dihapus lalu dibuat ulang.
     */
    private function seedMasterProductSales(): void
    {
        $this->command->info('🛒 Seeding stok & penjualan untuk halaman Produk Master...');

        $products = Product::whereIn('sku', array_column(self::TRIAL_PRODUCTS, 0))->get()->keyBy('sku');
        $logistik = User::where('username', 'logistik.gudang1')->first();
        $master = User::where('role', User::ROLE_MASTER)->orderBy('id')->first();
        $sales = User::where('role', User::ROLE_SALES)
            ->whereIn('username', ['sales.kota1', 'sales.kota2', 'sales.kab1', 'sales.kab2', 'sales.jombang1', 'sales.jombang2'])
            ->where('is_active', true)->whereNotNull('area_id')->with('asm')->get();
        $areas = Area::whereIn('id', $sales->pluck('area_id')->unique())->get()->keyBy('id');
        if ($products->isEmpty() || ! $logistik || ! $master || $sales->isEmpty()) {
            $this->command->warn('⚠️  SKU/Logistik/Sales trial tidak lengkap, skip seeding penjualan produk');

            return;
        }

        // 1. Bersihkan data lama SKU trial.
        $productIds = $products->pluck('id');
        $orderIds = Order::query()->where('notes', 'like', self::PRODUCT_SALES_MARKER.'%')->pluck('id');
        $requestIds = StockRequest::query()->whereIn('product_id', $productIds)->pluck('id');
        DB::transaction(function () use ($productIds, $orderIds, $requestIds) {
            DB::table('stock_movements')->whereIn('product_id', $productIds)->delete();
            DB::table('product_stocks')->whereIn('product_id', $productIds)->delete();
            DB::table('order_items')->whereIn('order_id', $orderIds)->delete();
            DB::table('orders')->whereIn('id', $orderIds)->delete();
            ApprovalLog::query()->where('subject_type', (new StockRequest)->getMorphClass())->whereIn('subject_id', $requestIds)->delete();
            DB::table('stock_requests')->whereIn('id', $requestIds)->delete();
        });
        // Produk "lama" diaktifkan dulu supaya bisa dijual di periode sebelumnya.
        Product::whereIn('sku', collect(self::TRIAL_PRODUCTS)->where(7, 'lama')->pluck(0))->update(['is_active' => true]);

        // 2. Rencana order (deterministik): hari ke-59..0 yang lalu, tanpa Minggu, per Sales.
        mt_srand(20261208);
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $sellable = collect(self::TRIAL_PRODUCTS)->filter(fn ($r) => array_sum(self::SALES_WEIGHT[$r[7]]) > 0 && $products->has($r[0]));
        $outletsByArea = Outlet::query()->active()->whereIn('area_id', $areas->keys())->get(['id', 'area_id'])->groupBy('area_id');
        $plan = [];
        $planned = []; // [sku][area_id] => qty
        for ($ago = 59; $ago >= 0; $ago--) {
            $day = $today->subDays($ago);
            if ($day->isSunday()) {
                continue;
            }
            $window = $ago <= 29 ? 1 : 0;
            foreach ($sales as $user) {
                $outlets = $outletsByArea->get($user->area_id);
                if (! $outlets || mt_rand(1, 100) > 70) {
                    continue;
                }
                $items = [];
                foreach ($sellable as $row) {
                    $weight = self::SALES_WEIGHT[$row[7]][$window];
                    if ($weight > 0 && mt_rand(1, 100) <= 12 * $weight) {
                        $items[$products[$row[0]]->id] = mt_rand(1, 4);
                        $planned[$row[0]][$user->area_id] = ($planned[$row[0]][$user->area_id] ?? 0) + $items[$products[$row[0]]->id];
                    }
                }
                if ($items !== []) {
                    $plan[] = ['day' => $day, 'sales' => $user, 'outlet' => $outlets[mt_rand(0, $outlets->count() - 1)]->id, 'items' => $items, 'status' => 'terverifikasi'];
                }
            }
        }
        // Beberapa order tidak dihitung: menunggu verifikasi (2 hari terakhir), ditolak, dibatalkan.
        foreach ([[1, 'menunggu'], [0, 'menunggu'], [3, 'ditolak'], [12, 'ditolak'], [6, 'dibatalkan']] as $i => [$ago, $status]) {
            $user = $sales[$i % $sales->count()];
            $outlets = $outletsByArea->get($user->area_id);
            $row = $sellable->filter(fn ($r) => $r[8] >= 20 && in_array($r[7], ['naik', 'stabil', 'turun'], true))->values()[$i];
            if ($outlets) {
                $plan[] = ['day' => $today->subDays($ago), 'sales' => $user, 'outlet' => $outlets->first()->id, 'items' => [$products[$row[0]]->id => 5], 'status' => $status];
            }
        }
        usort($plan, fn ($a, $b) => $a['day'] <=> $b['day']);

        // 3. Stok masuk awal (62 hari lalu): rencana terjual + stok akhir yang diinginkan, per area Sales.
        $stockRequests = app(StockRequestService::class);
        $approvals = app(ApprovalInboxService::class);
        $this->travel($today->subDays(61)->setTime(8, 0));
        foreach (self::TRIAL_PRODUCTS as $row) {
            [$sku, , , , , , , $profile, $final] = $row;
            if (in_array($profile, ['pending', 'ditolak'], true) || ! $products->has($sku)) {
                continue;
            }
            foreach ($areas as $area) {
                $qty = ($planned[$sku][$area->id] ?? 0) + $final;
                if ($qty <= 0) {
                    continue;
                }
                $request = $stockRequests->submitInput($products[$sku]->fresh(), $area, $qty, 'Stok awal gudang (trial)', $logistik);
                $approvals->decide('stock_input', $request->id, $master, 'approved');
            }
        }
        // Satu pengajuan stok menunggu approval (tampil sebagai pemberitahuan di detail produk).
        if ($products->has('TRX-004') && $areas->isNotEmpty()) {
            $this->travel($today->subDay()->setTime(15, 0));
            $stockRequests->submitInput($products['TRX-004']->fresh(), $areas->first(), 48, 'Kiriman pabrik minggu ini (trial)', $logistik);
        }

        // 4. Order lewat OrderService, diverifikasi/ditolak/dibatalkan sesuai rencana.
        $orders = app(OrderService::class);
        $count = ['terverifikasi' => 0, 'menunggu' => 0, 'ditolak' => 0, 'dibatalkan' => 0, 'gagal' => 0];
        foreach ($plan as $i => $p) {
            $this->travel($p['day']->setTime(9 + $i % 6, ($i * 7) % 60));
            try {
                $order = $orders->create($p['sales'], Outlet::find($p['outlet']), $p['items'], null, self::PRODUCT_SALES_MARKER);
                $this->travel($p['day']->setTime(16, ($i * 3) % 60));
                $asm = $p['sales']->asm ?? $master;
                match ($p['status']) {
                    'terverifikasi' => $orders->verify($order, $asm),
                    'ditolak' => $orders->reject($order, $asm, 'Outlet membatalkan pesanan saat dikonfirmasi.'),
                    'dibatalkan' => $orders->cancel($order, $p['sales'], 'Salah input jumlah.'),
                    default => null,
                };
                $count[$p['status']]++;
            } catch (ValidationException $e) {
                $count['gagal']++;
            }
        }

        // 5. Produk "lama" dinonaktifkan (masih punya riwayat penjualan periode sebelumnya).
        $this->travel($today->subDays(25)->setTime(10, 0));
        Product::whereIn('sku', collect(self::TRIAL_PRODUCTS)->where(7, 'lama')->pluck(0))->update(['is_active' => false]);

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        $negative = DB::table('product_stocks')->whereIn('product_id', $productIds)->where('quantity', '<', 0)->count();
        $this->command->info("   ✓ {$count['terverifikasi']} order terverifikasi, {$count['menunggu']} menunggu, "
            ."{$count['ditolak']} ditolak, {$count['dibatalkan']} dibatalkan ({$count['gagal']} gagal). Stok minus: {$negative}.");
    }

    /** Majukan/mundurkan jam server (dipakai service) ke waktu WIB tertentu. */
    private function travel(CarbonImmutable $wib): void
    {
        Carbon::setTestNow(Carbon::parse($wib->toIso8601String())->utc());
        CarbonImmutable::setTestNow($wib->utc());
    }

    /**
     * Titik check-in: dekat outlet (±10–60 m), atau ±250–400 m bila "di luar radius".
     * Outlet tanpa titik: dekat rata-rata titik outlet di areanya.
     *
     * @return array{0: float, 1: float}
     */
    private function checkInPoint(int $outletId, $areaOutlets, bool $outside, int $seed): array
    {
        $outlet = $areaOutlets->firstWhere('id', $outletId);
        $withPoint = $areaOutlets->whereNotNull('latitude');
        $lat = $outlet?->latitude ?? $withPoint->avg('latitude') ?? -7.47;
        $lng = $outlet?->longitude ?? $withPoint->avg('longitude') ?? 112.43;
        $meters = $outside ? 250 + $seed % 150 : 10 + $seed % 50;
        $deg = $meters / 111320; // 1 derajat lintang ≈ 111,32 km

        return [round((float) $lat + ($seed % 2 ? $deg : -$deg), 7), round((float) $lng, 7)];
    }

    /** JPEG placeholder di folder temp (dihapus setelah seeding). */
    private function placeholderPhoto(): string
    {
        $base = tempnam(sys_get_temp_dir(), 'trial-photo-');
        @unlink($base);
        $path = $base.'.jpg';
        $img = imagecreatetruecolor(480, 360);
        imagefill($img, 0, 0, imagecolorallocate($img, 226, 232, 240));
        imagefilledrectangle($img, 40, 40, 440, 320, imagecolorallocate($img, 148, 163, 184));
        imagestring($img, 5, 150, 170, 'FOTO KUNJUNGAN (TRIAL)', imagecolorallocate($img, 15, 23, 42));
        imagejpeg($img, $path, 70);
        imagedestroy($img);

        return $path;
    }

    /** Penanda baris absen buatan seeder ini (hanya baris ini yang dibuat/diubah/dihapus saat diulang). */
    public const LIVE_MARKER = '[trial] lokasi live';

    /**
     * Seed lokasi terakhir untuk halaman Sharelive Pengguna (/master/tagging-map/live).
     *
     * Tidak ada tabel lokasi live: lokasi terakhir = titik GPS terbaru dari absen / kunjungan
     * (LiveLocationService). Seeder ini membuat absen masuk HARI INI (WIB) untuk ASM & Sales
     * operasional, di sekitar area masing-masing (rata-rata titik outlet area), bergiliran:
     *   - Aktif       : check-in 1–4 menit lalu
     *   - Tidak aktif : check-in 15–60 menit lalu
     *   - Tanpa lokasi: tidak dibuat (baris buatan seeder sebelumnya dihapus)
     * Aman dijalankan ulang: hanya baris bertanda LIVE_MARKER yang dibuat/diubah/dihapus; absen
     * asli pengguna (tanpa penanda) tidak disentuh (pengguna itu dilewati).
     */
    private function seedMasterLiveLocations(): void
    {
        $this->command->info('📡 Seeding lokasi terakhir untuk Sharelive Pengguna...');

        $users = User::query()
            ->operational()
            ->whereIn('role', [User::ROLE_ASM, User::ROLE_SALES])
            ->orderBy('role')
            ->orderBy('id')
            ->get(['id', 'name', 'role', 'area_id']);

        if ($users->isEmpty()) {
            $this->command->warn('⚠️  Tidak ada ASM/Sales operasional, skip lokasi live');

            return;
        }

        // Pusat area = rata-rata titik outlet area itu; belum ada outlet bertitik (outlet di-seed
        // sesudah ini) -> koordinat kota area di bawah; tidak dikenal -> Mojokerto.
        $outletCenters = Outlet::query()
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->selectRaw('area_id, AVG(latitude) AS lat, AVG(longitude) AS lng')
            ->groupBy('area_id')
            ->get()
            ->keyBy('area_id');
        $cityCenters = [
            'Surabaya Pusat' => [-7.2575, 112.7521], 'Surabaya Timur' => [-7.3166, 112.7820],
            'Surabaya Barat' => [-7.2650, 112.6400], 'Sidoarjo' => [-7.4478, 112.7183],
            'Gresik' => [-7.1566, 112.6555], 'Mojokerto Kota' => [-7.4722, 112.4338],
            'Mojokerto Kabupaten' => [-7.5469, 112.4880], 'Jombang' => [-7.5460, 112.2330],
            'Malang Kota' => [-7.9666, 112.6326], 'Malang Kabupaten' => [-7.8800, 112.6400],
            'Pasuruan' => [-7.6453, 112.9075], 'Lamongan' => [-7.1167, 112.4167],
            'Bangkalan' => [-7.0455, 112.7351],
        ];
        $areaNames = Area::pluck('name', 'id');
        $centerOf = function (?int $areaId) use ($outletCenters, $cityCenters, $areaNames): array {
            $c = $areaId !== null ? $outletCenters->get($areaId) : null;
            if ($c) {
                return [(float) $c->lat, (float) $c->lng];
            }

            return $cityCenters[$areaNames->get($areaId)] ?? [-7.4722, 112.4338];
        };

        $faker = Faker::create('id_ID');
        $faker->seed(777);
        $now = CarbonImmutable::now('Asia/Jakarta');
        $counts = ['Aktif' => 0, 'Tidak aktif' => 0, 'Tanpa lokasi' => 0, 'Dilewati (punya absen asli)' => 0];

        foreach ($users->values() as $i => $user) {
            $kind = ['aktif', 'tidak_aktif', 'tanpa_lokasi'][$i % 3];
            $minutes = $kind === 'aktif' ? $faker->numberBetween(1, 4) : $faker->numberBetween(15, 60);
            $jitterLat = $faker->randomFloat(5, -0.012, 0.012);
            $jitterLng = $faker->randomFloat(5, -0.012, 0.012);

            // Baris buatan seeder sebelumnya (hari ini, atau kemarin bila dijalankan dekat tengah malam).
            $seeded = fn () => Attendance::query()
                ->where('user_id', $user->id)
                ->where('notes', self::LIVE_MARKER)
                ->whereIn('date', [$now->toDateString(), $now->subDay()->toDateString()]);

            if ($kind === 'tanpa_lokasi') {
                $seeded()->delete();
                $counts['Tanpa lokasi']++;

                continue;
            }

            $at = $now->subMinutes($minutes);
            $date = $at->toDateString();
            $existing = Attendance::where('user_id', $user->id)->where('date', $date)->first();

            if ($existing && $existing->notes !== self::LIVE_MARKER) {
                $counts['Dilewati (punya absen asli)']++;

                continue;
            }

            [$centerLat, $centerLng] = $centerOf($user->area_id);
            $lat = round($centerLat + $jitterLat, 7);
            $lng = round($centerLng + $jitterLng, 7);

            $seeded()->where('date', '!=', $date)->delete();
            Attendance::updateOrCreate(
                ['user_id' => $user->id, 'date' => $date],
                [
                    'area_id' => $user->area_id,
                    'check_in_at' => $at->utc(),
                    'check_in_latitude' => $lat,
                    'check_in_longitude' => $lng,
                    'check_in_status' => 'tepat_waktu',
                    'late_minutes' => null,
                    'check_out_at' => null,
                    'check_out_latitude' => null,
                    'check_out_longitude' => null,
                    'notes' => self::LIVE_MARKER,
                ],
            );
            $counts[$kind === 'aktif' ? 'Aktif' : 'Tidak aktif']++;
        }

        $this->command->table(['Status', 'Jumlah'], collect($counts)->map(fn ($c, $k) => [$k, $c])->values()->all());
    }

    /**
     * Buat atau perbarui satu akun user.
     */
    private function createUser(string $role, array $data, string $password, $faker): User
    {
        $phone = $faker->numerify('08##########');
        $nik = $data['has_nik'] ? $faker->numerify('35##############') : null;
        $rekening = $data['has_rekening'] ? $faker->numerify('##########') : null;
        
        $joinedAt = now()->subDays($data['joined_days_ago']);
        
        $position = match($role) {
            User::ROLE_ASM => 'Area Sales Manager',
            User::ROLE_LOGISTIK => 'Staff Logistik',
            default => null,
        };

        $user = User::updateOrCreate(
            ['username' => $data['username']],
            [
                'name' => $data['name'],
                'password' => $password,
                'role' => $role,
                'phone' => $phone,
                'email' => $data['email'],
                'nickname' => $data['nickname'],
                'area_id' => $data['area_id'],
                'joined_at' => $joinedAt,
                'position' => $position,
                'nik' => $nik,
                'bni_account_number' => $rekening,
                'payment_provider' => $rekening ? 'bni' : null,
                'account_holder_name' => $rekening ? $data['name'] : null,
                'is_active' => $data['is_active'],
                'approval_status' => User::APPROVAL_APPROVED,
                'approved_by' => 1, // Master ID
                'approved_at' => $joinedAt,
                'created_by' => 1, // Master ID
            ]
        );

        return $user;
    }

    /**
     * Cetak tabel ringkasan ke terminal.
     */
    private function printSummaryTable(array $users): void
    {
        $this->command->newLine();
        $this->command->table(
            ['Username', 'Nama', 'Role', 'Area', 'Status'],
            collect($users)->map(fn ($u) => [
                $u->username,
                strlen($u->name) > 30 ? substr($u->name, 0, 27) . '...' : $u->name,
                $u->roleLabel(),
                $u->area?->name ?? '-',
                $u->is_active ? 'Aktif' : 'Nonaktif',
            ])->toArray()
        );

        $asmCount = collect($users)->where('role', User::ROLE_ASM)->count();
        $logistikCount = collect($users)->where('role', User::ROLE_LOGISTIK)->count();
        $activeCount = collect($users)->where('is_active', true)->count();

        $this->command->info("📈 Total: {$asmCount} ASM, {$logistikCount} Logistik ({$activeCount} aktif)");
    }

    /**
     * Seed data untuk halaman Laporan Logistik Master (/master/logistics-report).
     * Membuat stock movements, stock requests, dan shipments 60 hari terakhir dengan pagination.
     * Aman dijalankan ulang (data idempotent dari seedMasterProductSales).
     */
    private function seedMasterLogisticsReport(): void
    {
        $this->command->info('📊 Seeding data untuk halaman Laporan Logistik Master...');

        // Data mutasi stok sudah dibuat oleh seedMasterProductSales() lewat OrderService
        $movementCount = DB::table('stock_movements')
            ->whereBetween('created_at', [now()->subDays(60)->startOfDay(), now()->endOfDay()])
            ->count();

        if ($movementCount >= 20) {
            $this->command->line("   ✓ {$movementCount} mutasi stok (dari orders & stock requests)");
        } else {
            $this->command->warn("   ⚠️  Hanya {$movementCount} mutasi (perlu ≥20 untuk pagination)");
        }

        // Tambahkan pengajuan stok dengan berbagai status
        $logistik = User::where('role', User::ROLE_LOGISTIK)->first();
        $master = User::where('role', User::ROLE_MASTER)->first();
        
        if ($logistik && $master) {
            $areas = Area::where('is_active', true)->limit(3)->get();
            $products = Product::where('approval_status', \App\Enums\ProductApprovalStatus::Approved)
                ->where('is_active', true)
                ->inRandomOrder()
                ->limit(10)
                ->get();

            $existingRequestCount = StockRequest::whereBetween('created_at', [now()->subDays(60)->startOfDay(), now()->endOfDay()])->count();
            $neededRequests = max(0, 25 - $existingRequestCount);

            if ($neededRequests > 0) {
                for ($i = 0; $i < $neededRequests; $i++) {
                    $product = $products->random();
                    $area = $areas->random();
                    $type = fake()->randomElement([\App\Enums\StockRequestType::Input, \App\Enums\StockRequestType::Edit]);
                    $status = fake()->randomElement([\App\Enums\RequestStatus::Pending, \App\Enums\RequestStatus::Approved, \App\Enums\RequestStatus::Rejected]);
                    
                    $currentStock = DB::table('product_stocks')
                        ->where('product_id', $product->id)
                        ->where('area_id', $area->id)
                        ->value('quantity') ?? 0;

                    $request = StockRequest::create([
                        'type' => $type,
                        'product_id' => $product->id,
                        'area_id' => $area->id,
                        'quantity' => $type === \App\Enums\StockRequestType::Input ? fake()->numberBetween(10, 100) : fake()->numberBetween(0, 200),
                        'stock_at_request' => $currentStock,
                        'reason' => fake()->randomElement(['Stok menipis', 'Produk laku keras', 'Restock rutin', 'Koreksi stok']),
                        'status' => $status,
                        'submitted_by' => $logistik->id,
                        'decided_by' => $status !== \App\Enums\RequestStatus::Pending ? $master->id : null,
                        'decided_at' => $status !== \App\Enums\RequestStatus::Pending ? now()->subDays(fake()->numberBetween(1, 30)) : null,
                        'rejection_note' => $status === \App\Enums\RequestStatus::Rejected ? fake()->randomElement(['Stok masih cukup', 'Belum waktunya restock', 'Data tidak valid']) : null,
                        'created_at' => now()->subDays(fake()->numberBetween(1, 60)),
                    ]);

                    // Jika approved, buat stock movement
                    if ($status === \App\Enums\RequestStatus::Approved && !$request->stock_movement_id) {
                        $qty = $type === \App\Enums\StockRequestType::Input 
                            ? $request->quantity 
                            : ($request->quantity - $currentStock);
                        
                        if ($qty != 0) {
                            $movement = app(\App\Services\StockService::class)->apply(
                                $product,
                                $area,
                                $qty,
                                \App\Enums\StockMovementType::StokMasuk,
                                "Pengajuan stok #{$request->id}",
                                null,
                                $logistik
                            );
                            
                            $request->update(['stock_movement_id' => $movement->id]);
                        }
                    }
                }
                
                $this->command->line("   ✓ {$neededRequests} pengajuan stok ditambahkan");
            }
        }

        // Hitung pengajuan SKU & stok
        $skuCount = $logistik ? Product::whereBetween('created_at', [now()->subDays(60)->startOfDay(), now()->endOfDay()])->where('created_by', $logistik->id)->count() : 0;
        $requestCount = StockRequest::whereBetween('created_at', [now()->subDays(60)->startOfDay(), now()->endOfDay()])->count();
        
        $this->command->line("   ✓ {$skuCount} pengajuan SKU, {$requestCount} pengajuan stok");
        $this->command->info('   📊 Laporan Logistik siap ditest');
    }

    /**
     * Seed akun Sales untuk ASM (halaman /asm/sales-accounts).
     * Membuat 20+ Sales untuk asm1 dengan campuran status aktif/nonaktif dan approval menunggu/disetujui/ditolak.
     * Aman dijalankan ulang: Sales trial milik ASM dihapus lalu dibuat ulang.
     */
    private function seedAsmSalesAccounts(): void
    {
        $this->command->info('👥 Seeding akun Sales untuk ASM (halaman Akun Sales ASM)...');

        $asm = User::where('username', 'asm')->first();
        if (! $asm) {
            $this->command->warn('⚠️  User asm tidak ditemukan, skip seeding sales accounts');
            return;
        }

        // Area ASM (dari rotasi atau yang ada)
        $areas = Area::whereIn('name', ['Mojokerto Kota', 'Mojokerto Kabupaten', 'Jombang'])->get();
        if ($areas->isEmpty()) {
            $this->command->warn('⚠️  Area untuk asm tidak ditemukan');
            return;
        }

        $master = User::where('role', User::ROLE_MASTER)->first();
        $faker = Faker::create('id_ID');

        $salesData = [
            // Aktif, disetujui (10 sales)
            ['name' => 'Budi Santoso', 'username' => 'budi_sales', 'area' => 'Mojokerto Kota', 'active' => true, 'approval' => User::APPROVAL_APPROVED],
            ['name' => 'Siti Aminah', 'username' => 'siti_sales', 'area' => 'Mojokerto Kota', 'active' => true, 'approval' => User::APPROVAL_APPROVED],
            ['name' => 'Ahmad Yani', 'username' => 'ahmad_sales', 'area' => 'Mojokerto Kabupaten', 'active' => true, 'approval' => User::APPROVAL_APPROVED],
            ['name' => 'Rina Wati', 'username' => 'rina_sales', 'area' => 'Mojokerto Kabupaten', 'active' => true, 'approval' => User::APPROVAL_APPROVED],
            ['name' => 'Dedi Kurniawan', 'username' => 'dedi_sales', 'area' => 'Jombang', 'active' => true, 'approval' => User::APPROVAL_APPROVED],
            ['name' => 'Maya Sari', 'username' => 'maya_sales', 'area' => 'Jombang', 'active' => true, 'approval' => User::APPROVAL_APPROVED],
            ['name' => 'Hendra Gunawan', 'username' => 'hendra_sales', 'area' => 'Mojokerto Kota', 'active' => true, 'approval' => User::APPROVAL_APPROVED],
            ['name' => 'Lina Marlina', 'username' => 'lina_sales', 'area' => 'Mojokerto Kabupaten', 'active' => true, 'approval' => User::APPROVAL_APPROVED],
            ['name' => 'Rudi Hartono', 'username' => 'rudi_sales', 'area' => 'Jombang', 'active' => true, 'approval' => User::APPROVAL_APPROVED],
            ['name' => 'Dewi Lestari', 'username' => 'dewi_sales', 'area' => 'Mojokerto Kota', 'active' => true, 'approval' => User::APPROVAL_APPROVED],
            
            // Nonaktif, disetujui (3 sales)
            ['name' => 'Eko Prasetyo', 'username' => 'eko_sales', 'area' => 'Mojokerto Kabupaten', 'active' => false, 'approval' => User::APPROVAL_APPROVED],
            ['name' => 'Fitri Handayani', 'username' => 'fitri_sales', 'area' => 'Jombang', 'active' => false, 'approval' => User::APPROVAL_APPROVED],
            ['name' => 'Guntur Wijaya', 'username' => 'guntur_sales', 'area' => 'Mojokerto Kota', 'active' => false, 'approval' => User::APPROVAL_APPROVED],
            
            // Menunggu approval (5 sales)
            ['name' => 'Indah Permata', 'username' => 'indah_sales', 'area' => 'Mojokerto Kota', 'active' => true, 'approval' => User::APPROVAL_PENDING],
            ['name' => 'Joko Susilo', 'username' => 'joko_sales', 'area' => 'Mojokerto Kabupaten', 'active' => true, 'approval' => User::APPROVAL_PENDING],
            ['name' => 'Kartika Sari', 'username' => 'kartika_sales', 'area' => 'Jombang', 'active' => true, 'approval' => User::APPROVAL_PENDING],
            ['name' => 'Lukman Hakim', 'username' => 'lukman_sales', 'area' => 'Mojokerto Kota', 'active' => true, 'approval' => User::APPROVAL_PENDING],
            ['name' => 'Nurul Hidayah', 'username' => 'nurul_sales', 'area' => 'Mojokerto Kabupaten', 'active' => true, 'approval' => User::APPROVAL_PENDING],
            
            // Ditolak (3 sales)
            ['name' => 'Oki Setiawan', 'username' => 'oki_sales', 'area' => 'Jombang', 'active' => true, 'approval' => User::APPROVAL_REJECTED],
            ['name' => 'Putri Rahayu', 'username' => 'putri_sales', 'area' => 'Mojokerto Kota', 'active' => true, 'approval' => User::APPROVAL_REJECTED],
            ['name' => 'Qori Maulana', 'username' => 'qori_sales', 'area' => 'Mojokerto Kabupaten', 'active' => true, 'approval' => User::APPROVAL_REJECTED],
        ];

        $count = 0;
        foreach ($salesData as $data) {
            $area = $areas->firstWhere('name', $data['area']);
            if (! $area) {
                continue;
            }

            $approvedAt = $data['approval'] === User::APPROVAL_APPROVED 
                ? now()->subDays(rand(10, 60)) 
                : null;

            $rejectionNote = $data['approval'] === User::APPROVAL_REJECTED
                ? 'Data tidak lengkap, silakan lengkapi NIK dan rekening bank.'
                : null;

            // Aman dijalankan ulang: akun dengan username sama (termasuk yang terhapus) diperbarui,
            // bukan dibuat ulang (username unik, soft delete tidak membebaskannya).
            $user = User::withTrashed()->updateOrCreate(['username' => $data['username']], [
                'name' => $data['name'],
                'nickname' => explode(' ', $data['name'])[0],
                'email' => $data['username'].'@trial.test',
                'password' => Hash::make('password'),
                'phone' => $faker->numerify('08##########'),
                'nik' => $data['approval'] !== User::APPROVAL_REJECTED ? $faker->numerify('35##############') : null,
                'bni_account_number' => $data['approval'] !== User::APPROVAL_REJECTED ? $faker->numerify('##########') : null,
                'position' => 'Sales',
                'role' => User::ROLE_SALES,
                'area_id' => $area->id,
                'asm_id' => $asm->id,
                'is_active' => $data['active'],
                'approval_status' => $data['approval'],
                'approved_by' => $approvedAt ? $master?->id : null,
                'approved_at' => $approvedAt,
                'rejection_note' => $rejectionNote,
                'created_by' => $asm->id,
                'created_at' => now()->subDays(rand(1, 90)),
            ]);
            if ($user->trashed()) {
                $user->restore();
            }

            $count++;
        }

        $this->command->info("   ✓ Dibuat {$count} akun Sales untuk asm (Suwanto)");
    }

    /**
     * Rotasi sales untuk halaman Rotasi Area Sales ASM (/asm/sales-rotations).
     *
     * Untuk ASM "asm" (Suwanto) dan "asm1" bila ada. Per sales operasional (aktif, disetujui) milik
     * ASM, di area ASM saat ini (AsmScope), jadwal tetap (bukan acak) yang tidak saling beririsan:
     * - 2 rotasi selesai  : H-150..H-91 dan H-90..H-31
     * - 1 rotasi berjalan : H-30..H+10 (sales terakhir sengaja TANPA rotasi berjalan -> "tanpa area")
     * - 1-2 rotasi akan datang: H+11..H+40, lalu (sales urutan genap) H+41..tanpa batas
     * Dengan 6 sales: ±31 rotasi, ±19 di tampilan default (berjalan & akan datang) -> lebih dari 1 halaman.
     *
     * Aman dijalankan ulang: rotasi bercatatan "[TRIAL]" milik sales tersebut dihapus lalu dibuat ulang.
     * Rotasi lain (bukan trial) tidak disentuh; periode yang beririsan dengannya dilewati (tanpa bentrok).
     */
    private function seedAsmSalesRotations(): void
    {
        $this->command->info('🔄 Seeding rotasi sales untuk ASM (halaman Rotasi Area Sales ASM)...');

        $today = CarbonImmutable::parse(SalesAreaRotation::today());
        $d = fn (?int $days) => $days === null ? null : $today->addDays($days)->toDateString();

        foreach (['asm', 'asm1'] as $username) {
            $asm = User::query()->where('username', $username)->where('role', User::ROLE_ASM)->first();
            if (! $asm) {
                continue;
            }

            $scope = AsmScope::for($asm);
            $areaIds = $scope->areaIds();
            $sales = User::query()->whereIn('id', $scope->salesIds())->orderBy('name')->get(['id', 'name', 'area_id']);

            if ($areaIds === [] || $sales->isEmpty()) {
                $this->command->warn("   ⚠️  {$username}: belum punya area atau sales operasional, rotasi sales dilewati");
                continue;
            }

            $created = DB::transaction(function () use ($asm, $sales, $areaIds, $d) {
                SalesAreaRotation::query()
                    ->whereIn('sales_id', $sales->pluck('id'))
                    ->where('notes', 'like', '[TRIAL]%')
                    ->delete();

                $count = 0;
                $last = $sales->count() - 1;

                foreach ($sales->values() as $i => $s) {
                    // Area sendiri bila masih area ASM, selain itu bergiliran di area ASM.
                    $home = $s->area_id && in_array((int) $s->area_id, array_map('intval', $areaIds), true) ? (int) $s->area_id : $areaIds[$i % count($areaIds)];
                    $other = $areaIds[($i + 1) % count($areaIds)];

                    // [area, mulai (hari dari sekarang), selesai (null = tanpa batas), catatan, diakhiri?]
                    $plan = [
                        [$other, -150, -91, 'selesai', true],
                        [$home, -90, -31, 'selesai', true],
                    ];
                    if ($i !== $last) {
                        $plan[] = [$home, -30, 10, 'berjalan', false];
                    }
                    $plan[] = [$other, 11, 40, 'akan datang', false];
                    if ($i % 2 === 0) {
                        $plan[] = [$home, 41, null, 'akan datang', false];
                    }

                    foreach ($plan as [$areaId, $from, $to, $label, $ended]) {
                        $start = $d($from);
                        $end = $d($to);

                        if (SalesAreaRotation::query()->overlappingForSales($s->id, $start, $end)->exists()) {
                            continue;
                        }

                        SalesAreaRotation::create([
                            'sales_id' => $s->id,
                            'area_id' => $areaId,
                            'start_date' => $start,
                            'end_date' => $end,
                            'notes' => "[TRIAL] Rotasi {$label}",
                            'created_by' => $asm->id,
                            'ended_by' => $ended ? $asm->id : null,
                        ]);
                        $count++;
                    }
                }

                return $count;
            });

            $this->command->info("   ✓ {$created} rotasi sales untuk {$username} ({$asm->name}), {$sales->count()} sales");
        }
    }
}
