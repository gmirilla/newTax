<?php

namespace App\Support;

use Illuminate\Support\Str;

/** What an owner could still do to make the listing more useful to shoppers, most useful first. */
class ListingTips
{
    /**
     * @param array{items:int,products_without_photo:int,services_without_photo:int,show_items:bool,logo:bool,tagline:bool,keywords:bool,description:int,orders:int,show_orders:bool} $f
     * @return list<array{text:string,to:?string}> "to" is a route name, or null when the field is on the settings page
     */
    public static function for(array $f): array
    {
        $tips = [];

        if ($f['items'] > 0 && ! $f['show_items']) {
            $tips[] = ['Show your products and services, so shoppers can find you by what you sell.', null];
        }
        if ($n = $f['products_without_photo']) {
            $tips[] = ["Add photos to {$n} " . Str::plural('product', $n) . '.', 'storefront.products.index'];
        }
        if ($n = $f['services_without_photo']) {
            $tips[] = ["Add photos to {$n} " . Str::plural('service', $n) . '.', 'storefront.services.index'];
        }
        if (! $f['logo']) {
            $tips[] = ['Upload your logo.', 'settings.company'];
        }
        if (! $f['tagline']) {
            $tips[] = ['Write a one-line tagline that says what you sell.', null];
        }
        if ($f['description'] < 120) {
            $tips[] = ['Write a little more in your shop description: what you sell, who it is for and how fast you deliver.', null];
        }
        if (! $f['keywords']) {
            $tips[] = ['Add search keywords, including other names people use for what you sell.', null];
        }
        if (! $f['show_orders'] && $label = OrderBadge::label($f['orders'])) {
            $tips[] = ["You can show \"{$label}\" on your listing. Tick the option below.", null];
        }

        return array_map(fn ($t) => ['text' => $t[0], 'to' => $t[1]], $tips);
    }
}
