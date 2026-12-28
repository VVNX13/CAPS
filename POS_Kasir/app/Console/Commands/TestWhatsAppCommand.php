<?php

namespace App\Console\Commands;

use App\Services\WhatsAppService;
use Illuminate\Console\Command;

class TestWhatsAppCommand extends Command
{
    protected $signature = 'wa:test {phone : Nomor WhatsApp tujuan (contoh: 081234567890)}';

    protected $description = 'Kirim pesan uji coba WhatsApp untuk memastikan konfigurasi gateway berjalan';

    public function handle(): int
    {
        $phone = (string) $this->argument('phone');

        $this->line('Driver : '.config('whatsapp.driver'));
        $this->line('Sender : '.config('whatsapp.sender_number'));
        $this->line('Active : '.(WhatsAppService::isConfigured() ? 'YES' : 'NO'));

        if (! WhatsAppService::isConfigured()) {
            $this->error('WhatsApp gateway belum aktif. Set WHATSAPP_ENABLED=true dan isi WHATSAPP_TOKEN di .env.');

            return self::FAILURE;
        }

        $ok = WhatsAppService::send(
            $phone,
            'Halo! Ini pesan uji coba dari *'.config('app.name').'* — notifikasi link status pesanan WhatsApp berhasil terhubung! 🌿',
            ['event' => 'cli_test']
        );

        if ($ok) {
            $this->info("Pesan uji coba berhasil dikirim ke {$phone}!");

            return self::SUCCESS;
        }

        $this->error("Gagal mengirim pesan ke {$phone}. Periksa storage/logs/laravel.log untuk detail.");

        return self::FAILURE;
    }
}
