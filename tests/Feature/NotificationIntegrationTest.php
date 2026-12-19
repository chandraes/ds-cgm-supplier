<?php

namespace Tests\Feature;

use App\Models\GroupWa;
use App\Models\PesanWa;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Memakai SQLite in-memory: database lokal berisi salinan production dan tidak boleh disentuh.
 */
class NotificationIntegrationTest extends TestCase
{
    private GroupWa $group;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'ds-notification.queue' => false, 'ds-notification.starsender.key' => 'fake', 'ds-notification.telegram.token' => '123:fake',
        ]);
        DB::purge('sqlite');
        Schema::create('group_was', function (Blueprint $table): void {
            $table->id();
            $table->string('untuk')->unique();
            $table->string('nama_group')->nullable();
            $table->string('group_id')->nullable();
            $table->timestamps();
        });
        Schema::create('pesan_was', function (Blueprint $table): void {
            $table->id();
            $table->longText('pesan');
            $table->string('tujuan');
            $table->boolean('status')->default(0);
            $table->timestamps();
        });
        (require base_path('vendor/chandraes/ds-notification/database/migrations/2026_12_19_000001_add_ds_notification_tables.php'))->up();
        $this->group = GroupWa::create(['untuk' => 'kas-besar', 'nama_group' => 'kas@g.us', 'group_id' => 'KAS', 'notification_mode' => 'whatsapp']);
        $this->actingAs(new User(['name' => 'Admin', 'role' => 'su']));
        Http::preventStrayRequests();
    }

    public function test_app_models_use_the_package_entry_point(): void
    {
        Http::fake(['api.starsender.online/api/send' => Http::response(['success' => true])]);

        $this->assertTrue(GroupWa::notify('kas-besar', 'saldo'));
        $this->assertFalse(GroupWa::notify('tidak-ada', 'saldo'));

        $message = PesanWa::sole();
        $this->assertSame(['kas-besar', 'sent', 1], [$message->category, $message->whatsapp_state, (int) $message->status]);
    }

    public function test_channel_switch_enables_telegram_after_verifying_the_group(): void
    {
        $this->group->update(['telegram_chat_id' => -100123]);
        Http::fake(['api.telegram.org/*/getChat' => Http::response(['ok' => true, 'result' => ['id' => -100123, 'type' => 'supergroup', 'title' => 'Kas Telegram']])]);

        $this->patchJson(route('pengaturan.wa.mode', $this->group->id), [
            'mode' => 'both', 'previous' => 'whatsapp', 'wa_id' => 'kas@g.us', 'chat_id' => '-100123',
        ])->assertOk()->assertJsonPath('mode', 'both');

        $this->group->refresh();
        $this->assertSame(['both', 'Kas Telegram'], [$this->group->notification_mode, $this->group->telegram_title]);
    }

    public function test_channel_switch_rejects_telegram_without_a_group(): void
    {
        Http::fake();

        $this->patchJson(route('pengaturan.wa.mode', $this->group->id), ['mode' => 'telegram', 'previous' => 'whatsapp', 'wa_id' => 'kas@g.us'])
            ->assertUnprocessable();

        $this->assertSame('whatsapp', $this->group->refresh()->notification_mode);
    }

    public function test_history_resends_only_the_failed_channel(): void
    {
        Http::fake(['api.starsender.online/api/send' => Http::sequence()->push(['success' => false], 503)->push(['success' => true])]);
        GroupWa::notify('kas-besar', 'saldo');
        $message = PesanWa::sole();
        $this->assertSame('failed', $message->whatsapp_state);

        $this->getJson(route('pengaturan.histori-pesan'))->assertOk()->assertJsonPath('rows.0.whatsapp.retry', true);
        $this->postJson(route('pengaturan.histori.resend', $message->id), ['channel' => 'whatsapp', 'attempt' => 1])
            ->assertOk()->assertJsonPath('row.whatsapp.state', 'sent');
        $this->postJson(route('pengaturan.histori.resend', $message->id), ['channel' => 'whatsapp', 'attempt' => 1])
            ->assertStatus(409);

        Http::assertSentCount(2);
    }

    public function test_pages_render_inside_the_app_layout(): void
    {
        Http::fake(['api.starsender.online/*' => Http::response('<html>Server Error</html>', 500)]);

        $this->get(route('pengaturan.wa'))->assertOk()->assertSee('Pengaturan notifikasi')->assertSee('aria-label="WhatsApp untuk Kas Besar"', false);
        $this->get(route('pengaturan.wa.edit', $this->group->id))->assertOk()->assertSee('Daftar grup WhatsApp belum dapat dimuat');
        $this->get(route('pengaturan.histori-pesan'))->assertOk()->assertSee('Histori notifikasi');
    }
}
