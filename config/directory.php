<?php

/**
 * Shop Directory settings (see docs/directory-listing-plan.md).
 */
return [
    // key => label. Keys are stored on the listing, so never rename one; add new ones at the end.
    'categories' => [
        'food'          => 'Food & Beverages',
        'groceries'     => 'Groceries & Supermarkets',
        'fashion'       => 'Fashion & Clothing',
        'beauty'        => 'Beauty & Personal Care',
        'health'        => 'Health & Pharmacy',
        'electronics'   => 'Electronics & Gadgets',
        'phones'        => 'Phones & Accessories',
        'home'          => 'Home & Furniture',
        'building'      => 'Building & Hardware',
        'auto'          => 'Auto Parts & Services',
        'agriculture'   => 'Agriculture & Farm Produce',
        'books'         => 'Books, Stationery & Office',
        'education'     => 'Education & Training',
        'events'        => 'Events & Entertainment',
        'printing'      => 'Printing & Branding',
        'cleaning'      => 'Cleaning & Laundry',
        'repairs'       => 'Repairs & Maintenance',
        'professional'  => 'Professional Services',
        'tech'          => 'IT & Digital Services',
        'logistics'     => 'Logistics & Delivery',
        'travel'        => 'Travel & Hospitality',
        'kids'          => 'Baby & Kids',
        'sports'        => 'Sports & Fitness',
        'crafts'        => 'Arts & Crafts',
        'other'         => 'Other',
    ],

    // A listing is shown only when the shop has at least this many published products and services.
    'min_items' => 3,

    // Minimum length of the shop description.
    'min_description' => 40,

    'per_page' => 12,
    'items_per_page' => 24,

    // Items shown in a shop's quick look.
    'look_items' => 8,

    // "20+ orders completed" appears from the first step, if the owner allows it.
    'order_steps' => [20, 50, 100, 250, 500, 1000, 5000],

    // An edit to a live listing stays live without a review when the shop meets all of these. A shop's
    // first listing, a new name and a new category always wait for a person.
    'auto_approve' => [
        'enabled'    => true,
        'min_days'   => 30,  // listed at least this long
        'min_orders' => 5,   // completed online orders
        'clean_days' => 90,  // no rejection, suspension or upheld report in this time
    ],

    'reviews' => [
        'min_for_rating' => 3,   // an average of one or two says little
        'ask_after_days' => 3,   // after the sale is confirmed
        'open_days'      => 180, // how long after the order a customer may review it
    ],

    // Sponsored places. Not on sale until a price (in naira, for the whole period) is set.
    'feature' => [
        'price'      => (float) env('DIRECTORY_FEATURE_PRICE', 0),
        'days'       => 30,
        'per_page'   => 2,   // most shown on one page of results
        'max_active' => 10,  // most sold at the same time
    ],

    // Most shops one device can keep in its saved list (they are looked up together).
    'saved_max' => 60,

    // Below this many live shops the front page also shows a few items, so it does not look empty.
    'mixed_below' => 20,

    // Days between telling existing owners and showing their items.
    'items_notice_days' => 7,

    // Items containing any of these stay out of the directory until a moderator allows them.
    // Prefer specific phrases: "gun" alone would hold back glue guns and spray guns.
    // After changing the list run: php artisan directory:screen-items
    'watch_terms' => [
        'pistol', 'rifle', 'shotgun', 'revolver', 'firearm', 'handgun', 'ammunition', 'ammo', 'live bullet', 'explosive', 'grenade', 'pepper spray', 'taser', 'stun gun',
        'tramadol', 'tramol', 'codeine', 'rohypnol', 'cocaine', 'heroin', 'cannabis', 'marijuana', 'indian hemp', 'methamphetamine', 'mkpuru mmiri', 'colorado weed', 'lsd', 'ecstasy pill',
        'misoprostol', 'abortion pill', 'abortion drug',
        'fake certificate', 'fake passport', 'fake id', 'fake currency', 'counterfeit', 'cloned card', 'cvv', 'bank logs', 'hacked account', 'hacking service',
        'escort service', 'escort girl', 'porn', 'pornography', 'sex worker', 'hookup service',
        'ivory', 'pangolin', 'human skull', 'human kidney', 'money ritual', 'double your money', 'ponzi', 'guaranteed returns',
    ],

    // The footer link appears once this many listings are live (an empty directory looks dead).
    'nav_min_listings' => 10,

    // State and category pages are only indexed (and put in the sitemap) from this many listings.
    'landing_min_listings' => 3,

    // This many different people reporting the same live listing suspends it until a moderator looks.
    'report_suspend_threshold' => 3,

    'report_reasons' => [
        'misleading' => 'Misleading or false information',
        'scam'       => 'Looks like a scam',
        'illegal'    => 'Illegal or prohibited goods or services',
        'offensive'  => 'Offensive content',
        'other'      => 'Something else',
    ],
];
