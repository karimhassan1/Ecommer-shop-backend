<?php

namespace Tests\Feature;

use App\Models\ProductVariant;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\CreatesCatalog;
use Tests\CreatesStaffUsers;
use Tests\TestCase;

/**
 * Variant videos and permanent media deletion.
 *
 * A variant can carry one optional product video, uploaded through the same
 * endpoint as photos; replacing or clearing it must delete the previous object
 * from the bucket (Oracle Cloud / S3 in production). Deleting a picture must
 * remove both the row and the object — unless the file is still referenced by
 * another variant, whose picture would otherwise break.
 */
class VariantVideoMediaTest extends TestCase
{
    use CreatesCatalog;
    use CreatesStaffUsers;
    use MakesGraphQLRequests;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /** Upload a video through the media endpoint and return its stored path. */
    protected function uploadVideo(): string
    {
        $admin = $this->adminUser();
        $file = UploadedFile::fake()->create('clip.mp4', 250, 'video/mp4');

        $response = $this->actingAs($admin)
            ->postJson('/api/uploads', ['file' => $file, 'kind' => 'video'])
            ->assertStatus(201);

        return (string) $response->json('path');
    }

    protected function attachVideo(ProductVariant $variant, ?string $path): void
    {
        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                mutation ($variant: ID!, $video: String) {
                    SaveVariantVideo(variant_id: $variant, video_url: $video) { id video_url }
                }
            ', ['variant' => (string) $variant->id, 'video' => $path])
            ->assertJsonMissingPath('errors');
    }

    protected function sellerWithVariant(): array
    {
        $seller = $this->staffUser(RoleSeeder::SELLER);
        $product = $this->clothingProduct(['seller_id' => $seller->id]);

        return [$seller, $product, $this->defaultVariant($product)];
    }

    public function test_a_video_can_be_uploaded_and_attached_to_a_variant(): void
    {
        [, , $variant] = $this->sellerWithVariant();

        $path = $this->uploadVideo();
        Storage::disk('public')->assertExists($path);

        $this->attachVideo($variant, $path);

        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'video_url' => $path,
        ]);
    }

    public function test_a_non_video_file_is_refused_for_the_video_slot(): void
    {
        $admin = $this->adminUser();
        $file = UploadedFile::fake()->create('notes.txt', 20, 'text/plain');

        $this->actingAs($admin)
            ->postJson('/api/uploads', ['file' => $file, 'kind' => 'video'])
            ->assertStatus(422);
    }

    public function test_replacing_or_clearing_a_video_deletes_the_previous_object(): void
    {
        [, , $variant] = $this->sellerWithVariant();

        $first = $this->uploadVideo();
        $this->attachVideo($variant, $first);

        $second = $this->uploadVideo();
        $this->attachVideo($variant, $second);

        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                mutation ($variant: ID!) {
                    SaveVariantVideo(variant_id: $variant, video_url: null) { id video_url }
                }
            ', ['variant' => (string) $variant->id])
            ->assertJsonMissingPath('errors');

        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'video_url' => null,
        ]);
        Storage::disk('public')->assertMissing($second);
    }

    public function test_a_seller_cannot_touch_another_sellers_variant(): void
    {
        [$owner, , $variant] = $this->sellerWithVariant();
        $stranger = $this->staffUser(RoleSeeder::SELLER);

        $path = $this->uploadVideo();

        $this->actingAs($stranger)
            ->graphQL(/** @lang GraphQL */ '
                mutation ($variant: ID!, $video: String) {
                    SaveVariantVideo(variant_id: $variant, video_url: $video) { id }
                }
            ', ['variant' => (string) $variant->id, 'video' => $path])
            ->assertGraphQLErrorMessage('You can only edit your own products.');

        $this->assertDatabaseMissing('product_variants', [
            'id' => $variant->id,
            'video_url' => $path,
        ]);
        $this->assertTrue($owner->is($owner));
    }

    public function test_a_path_outside_the_media_folder_cannot_be_attached(): void
    {
        [, , $variant] = $this->sellerWithVariant();

        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                mutation ($variant: ID!, $video: String) {
                    SaveVariantVideo(variant_id: $variant, video_url: $video) { id }
                }
            ', ['variant' => (string) $variant->id, 'video' => 'settings/app.php'])
            ->assertGraphQLErrorMessage('That video cannot be used here.');
    }

    public function test_deleting_a_picture_removes_the_row_and_the_object(): void
    {
        [, $product, $variant] = $this->sellerWithVariant();

        // The fixture attached 'products/test.jpg' as the main picture: give it
        // a real object, plus a second picture to promote on deletion.
        Storage::disk('public')->put('products/test.jpg', 'main');
        Storage::disk('public')->put('products/spare.jpg', 'spare');

        $primary = $variant->images()->orderBy('sort_order')->first();
        $spare = $variant->images()->create([
            'url' => 'products/spare.jpg',
            'sort_order' => 1,
            'is_primary' => false,
        ]);

        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                mutation ($variant: ID!, $image: ID!) {
                    DeleteVariantImage(variant_id: $variant, image_id: $image) { id }
                }
            ', ['variant' => (string) $variant->id, 'image' => (string) $primary->id])
            ->assertJsonMissingPath('errors');

        $this->assertDatabaseMissing('variant_images', ['id' => $primary->id]);
        Storage::disk('public')->assertMissing('products/test.jpg');
        Storage::disk('public')->assertExists('products/spare.jpg');

        // The remaining picture became the main one.
        $this->assertTrue((bool) $spare->fresh()->is_primary);
    }

    public function test_a_picture_shared_by_two_variants_keeps_its_file(): void
    {
        [, $product, $variant] = $this->sellerWithVariant();
        $other = $this->addVariant($product);

        Storage::disk('public')->put('products/test.jpg', 'shared');

        $mine = $variant->images()->orderBy('sort_order')->first();
        $theirs = $other->images()->create([
            'url' => 'products/test.jpg',
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        $this->actingAs($this->adminUser())
            ->graphQL(/** @lang GraphQL */ '
                mutation ($variant: ID!, $image: ID!) {
                    DeleteVariantImage(variant_id: $variant, image_id: $image) { id }
                }
            ', ['variant' => (string) $variant->id, 'image' => (string) $mine->id])
            ->assertJsonMissingPath('errors');

        $this->assertDatabaseMissing('variant_images', ['id' => $mine->id]);
        $this->assertDatabaseHas('variant_images', ['id' => $theirs->id]);
        Storage::disk('public')->assertExists('products/test.jpg');
    }

    public function test_the_card_variants_carry_the_video(): void
    {
        [, $product, $variant] = $this->sellerWithVariant();

        $path = $this->uploadVideo();
        $this->attachVideo($variant, $path);

        $cards = $product->fresh(['variants'])->card_variants;

        $this->assertSame(
            $path,
            collect($cards)->firstWhere('id', (int) $variant->id)['video_url'],
        );
    }
}
