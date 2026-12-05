<?php

declare(strict_types=1);

return [
    'table_prefix' => 'blog_',

    'tables' => [
        'categories' => 'categories',
        'tags' => 'tags',
        'posts' => 'posts',
        'post_tag' => 'post_tag',
        'comments' => 'comments',
        'reactions' => 'reactions',
        'flags' => 'flags',
        'reputation_ledgers' => 'reputation_ledgers',
        'user_suspensions' => 'user_suspensions',
        'custom_abilities' => 'custom_abilities',
        'slug_redirects' => 'slug_redirects',
        'images' => 'images',
    ],

    'reputation' => [
        'enabled' => true,
        'points' => [
            'post_published' => 50,
            'comment_approved' => 10,
            'like_received' => 5,
            'dislike_received' => -2,
            'like_given' => 1,
        ],
        'daily_cap' => 100,
    ],

    'moderation' => [
        'auto_filter_profanity' => true,
        'banned_words_file' => __DIR__.'/../resources/banned_words.txt',
        'banned_keywords' => [
            'abuse',
            'viagra',
            'casino',
            'free-crypto',
            'scam',
            'warez',
            'porn',
        ],
        'max_links_per_comment' => 2,
        'flag_threshold_for_quarantine' => 3,
    ],

    'guest_access' => [
        'allow_reading' => true,
        'allow_voting' => false,
        'allow_posting' => false,
    ],

    'search' => [
        'trending_gravity_decay' => 1.5,
        'popular_views_weight' => 0.1,
    ],

    'routes' => [
        'enabled' => false,
        'prefix' => 'api/blog',
        'middleware' => ['api'],
    ],

    'screens' => [
        'prefix' => '/blog',
    ],

    'seo' => [
        'base_url' => null,
        'site_name' => null,
        'brand_name' => null,
        'theme' => null,
        'accent_color' => null,
        'fallback_image_url' => null,
        'twitter_site' => null,
    ],

    'images' => [
        'enabled' => true,
        'preset' => 'image',
        'orphan_ttl_hours' => 24,
    ],
];
