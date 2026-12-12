<?php declare(strict_types=1);

namespace App\GraphQL\Mutations;

use App\Models\ProductVariant;
use App\Services\MediaService;
use GraphQL\Error\UserError;
use Nodesol\LaraQL\Attributes\Mutation;

/**
 * Attach, replace or clear a variant's product video.
 *
 * The video itself is uploaded through `/api/uploads?kind=video`, which hands
 * back a path inside the media folder; this mutation only wires that path onto
 * the variant. Replacing or clearing deletes the previous object from the
 * bucket (Oracle Cloud / S3 in production) — the column alone would leave an
 * unreachable file behind.
 */
#[Mutation(
    name: ' ',
    query: '@field(resolver:"SaveVariantVideo") @guard @permission(require: ["product.update"])',
    inputs: [
        'variant_id' => 'ID! @rules(apply:["required"])',
        // `null` clears the variant's video.
        'video_url' => 'String @rules(apply:["nullable","max:2048"])',
    ],
    return_type: 'ProductVariant!',
)]
class SaveVariantVideo
{
    public function __invoke($root, array $args)
    {
        $variant = ProductVariant::with('product')->find($args['variant_id']);

        if (! $variant) {
            throw new UserError('That variant could not be found.');
        }

        // Sellers may only touch the variants of their own products; the same
        // policy the product form enforces.
        if (! auth()->user()?->can('update', $variant->product)) {
            throw new UserError('You can only edit your own products.');
        }

        $next = isset($args['video_url']) && is_string($args['video_url'])
            ? trim($args['video_url'])
            : null;

        if ($next !== null) {
            $root = trim((string) config('media.folder', 'products'), '/');

            if (str_contains($next, '..')
                || ! str_starts_with(ltrim($next, '/'), $root.'/')
            ) {
                throw new UserError('That video cannot be used here.');
            }
        }

        $previous = $variant->video_url;

        if ($previous && $previous !== $next) {
            app(MediaService::class)->forget($previous);
        }

        $variant->video_url = $next;
        $variant->save();

        return $variant;
    }
}
