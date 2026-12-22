<?php

namespace Tests\Feature;

use App\Jobs\ProcessImagePipeline;
use App\Models\Batch;
use App\Models\Image;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Batch\BatchConcurrency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class WorkbenchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ai.gateway.retry_backoff_ms' => 0]);
        \Illuminate\Support\Facades\Cache::flush();
        $this->seed();
    }

    private function tenant(): Tenant
    {
        return Tenant::firstOrCreate(
            ['code' => 'WBTEST'],
            ['name' => '工作台测试影楼', 'quota' => 10000],
        );
    }

    private function user(Tenant $tenant, array $roles = ['super_admin']): User
    {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole($roles);
        return $user;
    }

    private function batch(Tenant $tenant, User $operator, array $capabilities = ['cutout']): Batch
    {
        return Batch::create([
            'batch_no' => \App\Services\NoGenerator::batchNo(),
            'tenant_id' => $tenant->id,
            'store_id' => 0,
            'name' => '婚纱照批次',
            'scene' => 'wedding',
            'capabilities' => $capabilities,
            'params' => [],
            'status' => 'created',
            'operator_id' => $operator->id,
        ]);
    }

    public function test_create_batch_via_api_inherits_preset_and_permissions(): void
    {
        $tenant = $this->tenant();
        $admin = $this->user($tenant);

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/batches', [
            'name' => '写真批次',
            'capabilities' => ['cutout', 'portrait_retouch'],
            'scene' => 'portrait',
        ]);

        $response->assertCreated()->assertJsonPath('name', '写真批次');
        $this->assertSame(['cutout', 'portrait_retouch'], $response->json('capabilities'));
        $this->assertSame($tenant->id, $response->json('tenant_id'));

        // 无 batch.create 权限的角色被拦截
        $outsider = $this->user($tenant, ['customer']);
        $this->actingAs($outsider, 'sanctum')->postJson('/api/v1/batches', ['name' => 'x'])
            ->assertForbidden();
    }

    public function test_add_images_deduplicates_by_sha256(): void
    {
        $tenant = $this->tenant();
        $batch = $this->batch($tenant, $this->user($tenant));

        $h1 = hash('sha256', 'a.jpg');
        $h2 = hash('sha256', 'b.jpg');

        $r = $this->actingAs($this->user($tenant), 'sanctum')->postJson("/api/v1/batches/{$batch->id}/images", [
            'images' => [
                ['original_path' => 'uploads/a.jpg', 'original_name' => 'a.jpg', 'sha256' => $h1],
                ['original_path' => 'uploads/a-dup.jpg', 'original_name' => 'a-dup.jpg', 'sha256' => $h1],
                ['original_path' => 'uploads/b.jpg', 'original_name' => 'b.jpg', 'sha256' => $h2],
            ],
        ]);

        $r->assertCreated()->assertJsonPath('added', 2)->assertJsonPath('duplicates', 1);
        $this->assertSame(2, $batch->fresh()->images()->count());
        $this->assertSame(2, (int) $batch->fresh()->total_images);
    }

    public function test_dispatch_enqueues_one_pipeline_job_per_pending_image(): void
    {
        Queue::fake();
        $tenant = $this->tenant();
        $batch = $this->batch($tenant, $this->user($tenant));
        $batch->images()->createMany([
            ['tenant_id' => $tenant->id, 'original_path' => 'a.jpg', 'original_name' => 'a.jpg', 'status' => 'pending'],
            ['tenant_id' => $tenant->id, 'original_path' => 'b.jpg', 'original_name' => 'b.jpg', 'status' => 'pending'],
        ]);
        $batch->update(['total_images' => 2]);

        $this->actingAs($this->user($tenant), 'sanctum')->postJson("/api/v1/batches/{$batch->id}/start")
            ->assertOk()->assertJsonPath('dispatched', 2);

        Queue::assertPushed(ProcessImagePipeline::class, 2);
        $this->assertSame('processing', $batch->fresh()->status);
    }

    public function test_pipeline_chains_capabilities_and_updates_progress(): void
    {
        $tenant = $this->tenant();
        $batch = $this->batch($tenant, $this->user($tenant), ['cutout', 'portrait_retouch']);
        $image = Image::create([
            'tenant_id' => $tenant->id, 'batch_id' => $batch->id,
            'original_path' => 'uploads/wedding.jpg', 'original_name' => 'wedding.jpg',
            'status' => 'pending',
        ]);
        $batch->update(['total_images' => 1]);

        // 直接同步执行 Job（测试队列为 sync），验证链式调用与结果落库
        app(ProcessImagePipeline::class, [
            'imageId' => $image->id,
            'batchId' => $batch->id,
            'capabilities' => ['cutout', 'portrait_retouch'],
            'params' => [],
        ])->handle(
            app(\App\Services\Ai\AiGateway::class),
            app(\App\Services\Batch\BatchService::class),
            new BatchConcurrency(limit: 4),
        );

        $fresh = $image->fresh();
        $this->assertSame('succeeded', $fresh->status);
        $this->assertNotNull($fresh->result_path);
        $this->assertSame(2, $fresh->tasks()->where('status', 'succeeded')->count());
        $this->assertSame('completed', $batch->fresh()->status);
        $this->assertSame(1, (int) $batch->fresh()->success_images);
    }

    public function test_progress_endpoint_reports_percent(): void
    {
        $tenant = $this->tenant();
        $batch = $this->batch($tenant, $this->user($tenant));
        foreach (['a.jpg', 'b.jpg', 'c.jpg', 'd.jpg'] as $n) {
            $batch->images()->create([
                'tenant_id' => $tenant->id, 'original_path' => $n, 'original_name' => $n,
                'status' => in_array($n, ['a.jpg', 'b.jpg']) ? 'succeeded' : 'pending',
            ]);
        }
        $batch->update(['total_images' => 4]);

        $r = $this->actingAs($this->user($tenant), 'sanctum')->getJson("/api/v1/batches/{$batch->id}/progress");

        $r->assertOk()->assertJsonPath('percent', 50)
            ->assertJsonPath('success_images', 2)
            ->assertJsonPath('status', 'processing');
    }

    public function test_retry_failed_requeues_only_failed_images(): void
    {
        Queue::fake();
        $tenant = $this->tenant();
        $batch = $this->batch($tenant, $this->user($tenant));
        $batch->images()->create(['tenant_id' => $tenant->id, 'original_path' => 'ok.jpg', 'original_name' => 'ok.jpg', 'status' => 'succeeded']);
        $batch->images()->create(['tenant_id' => $tenant->id, 'original_path' => 'bad.jpg', 'original_name' => 'bad.jpg', 'status' => 'failed', 'error_message' => 'x']);
        $batch->update(['total_images' => 2]);

        $this->actingAs($this->user($tenant), 'sanctum')->postJson("/api/v1/batches/{$batch->id}/retry-failed")
            ->assertOk()->assertJsonPath('retried', 1);

        Queue::assertPushed(ProcessImagePipeline::class, 1);
        $this->assertSame('pending', $batch->images()->where('original_name', 'bad.jpg')->first()->status);
    }

    public function test_concurrency_gate_limits_and_releases_slots(): void
    {
        \Illuminate\Support\Facades\Cache::flush();
        $gate = new BatchConcurrency(limit: 2);
        $this->assertTrue($gate->acquire(99));
        $this->assertTrue($gate->acquire(99));
        $this->assertFalse($gate->acquire(99));
        $this->assertSame(2, $gate->current(99));
        $gate->release(99);
        $this->assertTrue($gate->acquire(99));
        $gate->clear(99);
    }

    public function test_download_zips_successful_results(): void
    {
        Storage::put('results/wedding.png', 'PNG-CONTENT');
        $tenant = $this->tenant();
        $batch = $this->batch($tenant, $this->user($tenant));
        $batch->images()->create([
            'tenant_id' => $tenant->id, 'original_path' => 'uploads/wedding.jpg',
            'original_name' => 'wedding.jpg', 'status' => 'succeeded',
            'result_path' => 'results/wedding.png',
        ]);
        $batch->update(['total_images' => 1]);

        $response = $this->actingAs($this->user($tenant), 'sanctum')
            ->get("/api/v1/batches/{$batch->id}/download");

        $response->assertOk();
        // 应返回二进制下载响应，压缩包已生成在 storage（发送后由框架清理）
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $response->baseResponse);
        $zipPath = storage_path('app/tmp/'.$batch->batch_no.'.zip');
        $this->assertFileExists($zipPath);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);
        $this->assertGreaterThan(0, $zip->numFiles);
        $zip->close();
    }

    public function test_batch_progress_accurate_for_100_images(): void
    {
        $tenant = $this->tenant();
        $batch = $this->batch($tenant, $this->user($tenant));
        $items = [];
        for ($i = 1; $i <= 100; $i++) {
            $items[] = ['original_path' => "uploads/bulk_{$i}.jpg", 'original_name' => "bulk_{$i}.jpg"];
        }

        $r = $this->actingAs($this->user($tenant), 'sanctum')->postJson("/api/v1/batches/{$batch->id}/images", ['images' => $items]);
        $r->assertCreated()->assertJsonPath('added', 100)->assertJsonPath('total_images', 100);

        // 模拟 80 成功 / 20 失败，验证进度口径
        $batch->images()->where('id', '<=', $batch->images()->first()->id + 79)->update(['status' => 'succeeded']);
        $batch->images()->where('status', 'pending')->update(['status' => 'failed']);

        $p = $this->actingAs($this->user($tenant), 'sanctum')->getJson("/api/v1/batches/{$batch->id}/progress");
        $p->assertOk()
            ->assertJsonPath('total_images', 100)
            ->assertJsonPath('success_images', 80)
            ->assertJsonPath('failed_images', 20)
            ->assertJsonPath('percent', 100)
            ->assertJsonPath('status', 'completed');
    }

    public function test_tenant_isolation_blocks_cross_tenant_batch(): void
    {
        $tenantA = $this->tenant();
        $tenantB = Tenant::create(['name' => '其他影楼', 'code' => 'OTHER', 'quota' => 100]);
        $batch = $this->batch($tenantB, $this->user($tenantB));

        $this->actingAs($this->user($tenantA), 'sanctum')->getJson("/api/v1/batches/{$batch->id}")
            ->assertNotFound();
    }
}
