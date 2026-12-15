<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Auto Tagging — Closed Classification Lists
    |--------------------------------------------------------------------------
    |
    | A source is classified across two independent axes:
    |
    |   topic   → WHAT is the source about? (at most one)
    |   purpose → WHAT KIND of source is it? (at most one)
    |
    | Both are closed lists. The model cannot invent values outside them and
    | leaves the field EMPTY if there is not enough evidence — a wrong tag is
    | worse than no tag.
    |
    | 'definition' goes into both the model prompt and human documentation.
    | If a definition includes "not X, that is Y", that boundary has been
    | ambiguous in practice; consider why before changing it.
    |
    | 'icon' is for UI display only, not sent to the model: Phosphor icon name
    | without the 'phosphor-' prefix or '-fill' suffix
    | (TaggingVocabulary::tagIcon adds the filled variant). No color by design.
    |
    | These lists are independent of sources.source_type ('email'/'rss') and
    | sources.origin ('manual'/'youtube'). Those are technical fields; these
    | are product fields.
    |
    | NOTE — restart queue workers after modifying this file. The list is
    | embedded into the model schema as an enum and each worker reads config at
    | boot: a running worker keeps classifying with the old list without error
    | and will never produce newly added categories.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Default Gemini Model
    |--------------------------------------------------------------------------
    |
    | Used when Google Gemini is active and the owner has not set a model in
    | Settings > AI. It must support structured output.
    | A small model is enough for picking from a closed list; larger models that
    | think before answering cost many times more per source.
    |
    | Temperature is zero where supported: classification does not need
    | sampling. This does not make models fully deterministic, so reclassifying
    | the same source without reason only causes unnecessary tag churn.
    |
    */
    'model' => env('TAGGING_MODEL', 'gemini-3.5-flash-lite'),

    /*
    |--------------------------------------------------------------------------
    | Topics
    |--------------------------------------------------------------------------
    */
    'topics' => [
        'ai_data_science' => [
            'label' => 'AI & Data Science',
            'icon' => 'brain',
            'definition' => 'Artificial intelligence, machine learning, LLMs, data science and analytics. Announcements from an AI product itself belong under its own topic with purpose=company_updates rather than here.',
        ],
        'software_development' => [
            'label' => 'Software Development',
            'icon' => 'code',
            'definition' => 'Programming languages, frameworks, libraries, and software engineering practice. Infrastructure and deployment belong to devops_infrastructure.',
        ],
        'devops_infrastructure' => [
            'label' => 'DevOps & Infrastructure',
            'icon' => 'cloud',
            'definition' => 'Cloud infrastructure, containers, CI/CD, observability, and systems administration. Writing code itself is software_development.',
        ],
        'cybersecurity' => [
            'label' => 'Cybersecurity',
            'icon' => 'shield-check',
            'definition' => 'Vulnerabilities, offense and defense, privacy technologies, and security research.',
        ],
        'web3_blockchain' => [
            'label' => 'Web3 & Blockchain',
            'icon' => 'currency-btc',
            'definition' => 'Blockchain, cryptocurrency, and decentralized applications. If primarily crypto investment advice, use finance_investing.',
        ],
        'consumer_tech' => [
            'label' => 'Consumer Tech',
            'icon' => 'device-mobile',
            'definition' => 'Consumer electronics and devices: phones, laptops, headphones, smart home, wearables — reviews, comparisons, setup, and consumer tech news. For device users; software_development is for developers. Cameras and lenses are photography, game consoles and hardware are gaming, vehicles are automotive. Tech from a science or education angle is science; electronic components, maker projects, and DIY hardware are crafts_diy. The criterion is not the product itself, but the audience: consumers buying it vs. people learning or building.',
        ],
        'design' => [
            'label' => 'Design',
            'icon' => 'pen-nib',
            'definition' => 'Graphic design, UI/UX, product design, design systems, typography, and typefaces.',
        ],
        'photography' => [
            'label' => 'Photography',
            'icon' => 'camera',
            'definition' => 'Photography practice, gear, editing, and the photography business.',
        ],
        'arts' => [
            'label' => 'Arts & Culture',
            'icon' => 'palette',
            'definition' => 'Visual arts, exhibitions, art history, and cultural life. Hands-on crafts are crafts_diy; screen storytelling is film_tv.',
        ],
        'architecture_urbanism' => [
            'label' => 'Architecture & Urbanism',
            'icon' => 'buildings',
            'definition' => 'Architecture, urban planning, and the built environment. Home interior organization is home_garden.',
        ],
        'business' => [
            'label' => 'Business & Startups',
            'icon' => 'briefcase',
            'definition' => 'Entrepreneurship, company management, industry analysis, and funding rounds. Personal money management is finance_investing.',
        ],
        'marketing' => [
            'label' => 'Marketing & Growth',
            'icon' => 'megaphone',
            'definition' => 'Marketing, SEO, growth, advertising, and content strategy.',
        ],
        'careers' => [
            'label' => 'Careers & Hiring',
            'icon' => 'identification-badge',
            'definition' => 'Job search, hiring, career development, work life, and job boards.',
        ],
        'finance_investing' => [
            'label' => 'Finance & Investing',
            'icon' => 'chart-line-up',
            'definition' => 'Markets, investing, personal finance, and economics. Building and running a company is business.',
        ],
        'productivity' => [
            'label' => 'Productivity',
            'icon' => 'check-square',
            'definition' => 'Work methods, note-taking, time management, and tools supporting them.',
        ],
        'education' => [
            'label' => 'Education & Learning',
            'icon' => 'graduation-cap',
            'definition' => 'Teaching, courses, academic life, and learning methods. A source teaching a specific subject gets that subject\'s tag.',
        ],
        'science' => [
            'label' => 'Science',
            'icon' => 'flask',
            'definition' => 'Natural sciences, research, space and astronomy, and science journalism. Not consumer tech products.',
        ],
        'environment_sustainability' => [
            'label' => 'Environment & Sustainability',
            'icon' => 'leaf',
            'definition' => 'Climate, ecology, sustainability, and energy transition.',
        ],
        'history' => [
            'label' => 'History',
            'icon' => 'scroll',
            'definition' => 'Historical narrative and research. Current political events are politics_current_events.',
        ],
        'philosophy_religion' => [
            'label' => 'Philosophy & Religion',
            'icon' => 'yin-yang',
            'definition' => 'Philosophy, religion, spirituality, and ethics. Psychological well-being is mental_health.',
        ],
        'politics_current_events' => [
            'label' => 'Politics & Current Events',
            'icon' => 'bank',
            'definition' => 'Politics, public policy, current debate, and commentary. If primarily neutral news reporting, use news_journalism.',
        ],
        'news_journalism' => [
            'label' => 'News & Journalism',
            'icon' => 'newspaper',
            'definition' => 'General news reporting and journalism. A publication focused on a single domain gets that domain\'s tag.',
        ],
        'health_fitness' => [
            'label' => 'Health & Fitness',
            'icon' => 'heartbeat',
            'definition' => 'Physical health, nutrition, exercise, and medicine. Mental well-being is mental_health.',
        ],
        'mental_health' => [
            'label' => 'Mental Health & Mindfulness',
            'icon' => 'flower-lotus',
            'definition' => 'Mental health, therapy, meditation, and mindfulness.',
        ],
        'personal_development' => [
            'label' => 'Personal Development',
            'icon' => 'plant',
            'definition' => 'Self-improvement, habits, relationships, and self-management. Work methods are productivity.',
        ],
        'parenting_family' => [
            'label' => 'Parenting & Family',
            'icon' => 'baby',
            'definition' => 'Parenting, child development, and family life.',
        ],
        'food_drink' => [
            'label' => 'Food & Drink',
            'icon' => 'fork-knife',
            'definition' => 'Food, recipes, cooking, drinks, and restaurants.',
        ],
        'travel' => [
            'label' => 'Travel',
            'icon' => 'airplane-tilt',
            'definition' => 'Travel, destinations, accommodation, and travelogues.',
        ],
        'outdoors' => [
            'label' => 'Outdoors',
            'icon' => 'tent',
            'definition' => 'Fishing, hunting, camping, hiking, and outdoor activities. Competitive sports are sports; travelogues are travel.',
        ],
        'home_garden' => [
            'label' => 'Home & Garden',
            'icon' => 'house-line',
            'definition' => 'Home organization, interiors, gardening, and home maintenance. DIY projects are crafts_diy.',
        ],
        'crafts_diy' => [
            'label' => 'Crafts & DIY',
            'icon' => 'hammer',
            'definition' => 'Handicrafts, artisan work, DIY projects, and workshop builds.',
        ],
        'fashion' => [
            'label' => 'Fashion & Style',
            'icon' => 't-shirt',
            'definition' => 'Fashion, clothing, style, and accessories.',
        ],
        'gaming' => [
            'label' => 'Gaming',
            'icon' => 'game-controller',
            'definition' => 'Video games, gaming culture, and game development. If primarily game engine engineering, use software_development.',
        ],
        'music' => [
            'label' => 'Music',
            'icon' => 'music-notes',
            'definition' => 'Music, musicians, production and gear, and the music industry.',
        ],
        'film_tv' => [
            'label' => 'Film & TV',
            'icon' => 'film-slate',
            'definition' => 'Cinema, television series, video production, and screen storytelling.',
        ],
        'entertainment_lifestyle' => [
            'label' => 'Entertainment & Lifestyle',
            'icon' => 'popcorn',
            'definition' => 'Sources whose primary aim is entertaining or sharing personal life: humor, comedy, reaction videos, trivia, daily life vlogs, and multi-topic personal channels. The description itself must indicate this; having a person\'s name or personal site is not enough — if there is no evidence, leave topic empty. If there is a clear topic, choose that topic.',
        ],
        'books_literature' => [
            'label' => 'Books & Literature',
            'icon' => 'book-open',
            'definition' => 'Books, writing, literature, and reading across all genres.',
        ],
        'sports' => [
            'label' => 'Sports',
            'icon' => 'soccer-ball',
            'definition' => 'Sports competitions, teams, and athletes. Personal exercise is health_fitness.',
        ],
        'automotive' => [
            'label' => 'Automotive',
            'icon' => 'car',
            'definition' => 'Cars, motorcycles, vehicle technology, and car culture.',
        ],
        'pets' => [
            'label' => 'Pets & Animals',
            'icon' => 'paw-print',
            'definition' => 'Pets, animal care, and wildlife.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Source Purposes
    |--------------------------------------------------------------------------
    |
    | This axis is mainly useful for email: a newsletter and a billing notice
    | can share the same topic, but are different things to the user.
    |
    */
    'purposes' => [
        'publication' => [
            'label' => 'Publication',
            'icon' => 'newspaper-clipping',
            'definition' => 'Regularly publishing editorial source — newsletter, magazine, news site, YouTube channel, personal blog. Regardless of whether the publisher is an organization or an individual.',
        ],
        'company_updates' => [
            'label' => 'Company Updates',
            'icon' => 'rocket-launch',
            'definition' => 'Announcements from a company making a product or platform about its own product — release notes, product blog, company news. If it sells items you pick from a catalog, use store. Account-specific transactional messages are service_notifications.',
        ],
        'service_notifications' => [
            'label' => 'Service Notifications',
            'icon' => 'bell',
            'definition' => 'Account-specific transactional messages from a service you use — invoices, alerts, reports, security notices. Broadcast announcements are company_updates.',
        ],
        'social_notifications' => [
            'label' => 'Social Notifications',
            'icon' => 'chat-circle-dots',
            'definition' => 'Interaction notifications from social platforms — mentions, follows, replies, recommendations.',
        ],
        'store' => [
            'label' => 'Store',
            'icon' => 'storefront',
            'definition' => 'A source selling you something — shop, brand, type foundry, stock media provider, course seller, or package-based service provider such as hosting. A company whose product is software or a platform is company_updates, even if it has paid plans. The criterion is the publisher\'s business, not the message content: if there is a catalog to browse and buy from, it is store even if the message is editorial rather than a promo. A company talking about its own product/platform is company_updates; account-specific messages like orders and shipping are service_notifications.',
        ],
        'community' => [
            'label' => 'Community',
            'icon' => 'users-three',
            'definition' => 'Digests from a forum, group, or discussion space — multi-voice sources without a single publisher.',
        ],
        'institution' => [
            'label' => 'Institution',
            'icon' => 'columns',
            'definition' => 'Sources from a public institution, university, professional association, or non-profit organization.',
        ],
    ],
];
