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

    // The footer link appears once this many listings are live (an empty directory looks dead).
    'nav_min_listings' => 10,

    // This many different people reporting the same live listing suspends it until a moderator looks.
    // State and category pages are only indexed (and put in the sitemap) from this many listings.
    'landing_min_listings' => 3,

    'report_suspend_threshold' => 3,

    'report_reasons' => [
        'misleading' => 'Misleading or false information',
        'scam'       => 'Looks like a scam',
        'illegal'    => 'Illegal or prohibited goods or services',
        'offensive'  => 'Offensive content',
        'other'      => 'Something else',
    ],
];
