<?php declare(strict_types=1);

namespace App\GraphQL\Mutations;

use App\Models\ProductVariant;
use App\Models\VariantImage;
use App\Services\MediaService;
use GraphQL\Error\UserError;
use Illuminate\Support\Facades\DB;
use Nodesol\LaraQL\Attributes\Mutation;

/**
 * Remove one picture from a variant — for good.
 *
 * The admin panel asks for confirmation first; when it arrives, the row goes
 * and the object is deleted from the bucket (Oracle Cloud / S3 in production),
 * so nothing is left orphaned in storage.
 *
 * The same file can be attached to several variants. In that case only this
 * row is removed and the object stays until its last reference goes — the
 * shared guard lives on the model too, this mutation simply does the row
 * delete directly so the two rules can never disagree.
 */
#[Mutation(
    name: ' ',
    query: '@field(resolver:"DeleteVariantImage") @guard @permission(require: ["product.update"])',
    inputs: [
        'variant_id' => 'ID! @rules(apply:["required"])',
        'image_id' => 'ID! @rules(apply:["required"])',
    ],
    return_type: 'ProductVariant!',
)]
class DeleteVariantImage
{
    public function __invoke($root, array $args)
    {
        $variant = ProductVariant::with('product')->find($args['variant_id']);

        if (! $variant) {
            throw new UserError('That variant could not be found.');
        }

        if (! auth()->user()?->can('update', $variant->product)) {
            throw new UserError('You can only edit your own products.');
        }

        $image = $variant->images()->whereKey($args['image_id'])->first();

        if (! $image) {
            throw new UserError('That picture could not be found.');
        }

        $url = $image->getRawOriginal('url');
        $wasPrimary = (bool) $image->is_primary;

        // A direct table delete skips the model's own file-deletion hook: the
        // object goes below, but only when no other row still references it.
        $shared = VariantImage::query()
            ->where('url', $url)
            ->whereKeyNot($image->getKey())
            ->exists();

        DB::table($image->getTable())
            ->where('id', $image->getKey())
            ->delete();

        if (! $shared) {
            app(MediaService::class)->forget($url);
        }

        // A deleted main photo promotes the first one that is left, so the
        // variant never renders without a primary picture.
        if ($wasPrimary) {
            $replacement = $variant->images()->orderBy('sort_order')->first();

            if ($replacement) {
                $variant->images()->update(['is_primary' => false]);
                $replacement->refresh()->update(['is_primary' => true]);
            }
        }

        $variant->unsetRelation('images');

        return $variant->fresh(['images']);
    }
}
