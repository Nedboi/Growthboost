{{-- ============================================================
    GrowthBoost — AI Business Growth Team Landing Page
    Uses existing UI/UX language: Bootstrap, AOS, Bootstrap Icons,
    .i-btn, .section-title-one, .choose-card, .i-card, .pb-110, etc.
    Custom component classes are defined in custom.css
--}}

{{-- ============================================================
    1. HERO SECTION
--============================================================ --}}
<section class="banner-section mb-110 gb-hero" id="hero">
    <div class="container-fluid px-0">
        <div class="banner-wrapper">
            <div class="row align-items-center gy-5">
                <div class="col-xl-6 col-lg-6">
                    <div class="banner-content" data-aos="fade-right" data-aos-duration="1000">
                        <div class="gb-hero-badge mb-20">
                            <span class="gb-pulse-dot"></span>
                            <span class="fs-14 text--primary fw-bold">AI-Powered Business Growth Platform</span>
                        </div>
                        <h1>Meet Your <span class="text--primary">AI Business</span> Growth Team.</h1>
                        <p class="gb-hero-sub">
                            GrowthBoost is an AI-powered business growth platform that works around the clock to attract customers, market your products, increase sales, improve your Google visibility, and automate your daily business operations.
                        </p>
                        <p class="gb-hero-tagline">
                            <strong>It doesn't just build you a website.</strong><br>
                            <strong>It actively grows your business.</strong>
                        </p>
                        <div class="banner-buttons d-flex justify-content-start align-items-center gap-3 flex-wrap">
                            <a href="#final-cta" class="i-btn btn--lg btn--primary capsuled">
                                🚀 Start Growing Today
                            </a>
                            <div class="circle-container">
                                <div class="circleButton">
                                    <span>
                                        <a id="video-link" data-maxwidth="1000px" data-autoplay="true" data-vbtype="video" href="https://www.youtube.com/watch?v=dQw4w9WgXcQ">
                                            <i class="bi bi-play-fill"></i>
                                        </a>
                                    </span>
                                </div>
                            </div>
                            <span class="fs-15 text--light">▶ Watch Demo</span>
                        </div>
                    </div>
                </div>
                <div class="col-xl-6 col-lg-6">
                    <div class="gb-hero-visual" data-aos="zoom-in" data-aos-duration="1000">
                        <img src="{{ asset('images/growthboost-hero.jpg') }}" alt="GrowthBoost AI Dashboard" class="img-fluid rounded-3 shadow-sm w-100">
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    APP INSTALL SECTION (mobile app / PWA)
--============================================================ --}}
<section class="gb-appinstall-section py-110 bg-light" id="app-install">
    <div class="container">
        <div class="row align-items-center gy-5">
            <div class="col-lg-6 order-lg-last">
                <div class="gb-appinstall-phone">
                    <div class="gb-appinstall-phone-notch"></div>
                    <div class="gb-appinstall-screen">
                        <div class="gb-appinstall-screen-icon">
                            <img src="{{ asset('public/pwa/icons/icon-192.png') }}" alt="GrowthBoost" width="72" height="72" class="gb-appinstall-screen-icon" />
                        </div>
                        <div class="gb-appinstall-screen-name">GrowthBoost AI</div>
                        <div class="gb-appinstall-screen-sub">Your AI business assistant</div>
                        <div class="gb-appinstall-screen-grid">
                            <span><i class="bi bi-robot"></i><span>AI Copilot</span></span>
                            <span><i class="bi bi-shop"></i><span>Store</span></span>
                            <span><i class="bi bi-megaphone"></i><span>Campaigns</span></span>
                            <span><i class="bi bi-graph-up-arrow"></i><span>Analytics</span></span>
                        </div>
                        <div class="gb-appinstall-homescreen">
                            <img src="{{ asset('public/pwa/icons/icon-192.png') }}" alt="Home screen" width="56" height="56" />
                            <em>Added to Home Screen</em>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6 order-lg-first">
                <div class="gb-appinstall-kicker" data-aos="fade-up" data-aos-duration="700">
                    {{ translate('Get the Mobile App') }}
                </div>
                <h2 class="gb-appinstall-title" data-aos="fade-up" data-aos-duration="800">
                    {{ translate('GrowthBoost, in your pocket.') }}
                </h2>
                <p class="gb-appinstall-text" data-aos="fade-up" data-aos-duration="900">
                    {{ translate('Install GrowthBoost to your home screen for full-screen mode, offline support, push notifications and faster access to your dashboard — just like a native app. No app store required.') }}
                </p>
                <ul class="gb-appinstall-perks" data-aos="fade-up" data-aos-duration="1000">
                    <li><i class="bi bi-check2"></i> {{ translate('One-tap install') }}</li>
                    <li><i class="bi bi-check2"></i> {{ translate('Works offline') }}</li>
                    <li><i class="bi bi-check2"></i> {{ translate('Push notifications') }}</li>
                    <li><i class="bi bi-check2"></i> {{ translate('No app store download') }}</li>
                </ul>
                <div class="gb-appinstall-actions" data-aos="fade-up" data-aos-duration="1100">
                    <button type="button" class="i-btn btn--lg btn--primary capsuled" data-gb-pwa-install>
                        <i class="bi bi-download"></i> {{ translate('Install App') }}
                    </button>
                    <span class="gb-appinstall-note">
                        {{ translate('Opens the browser install prompt. Already installed? It will launch in full-screen mode.') }}
                    </span>
                </div>
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    2. TRUST SECTION
--============================================================ --}}
<section class="gb-trust-section pb-110">
    <div class="container">
        <div class="row justify-content-center mb-60">
            <div class="col-lg-8">
                <div class="section-title-one text-center" data-aos="fade-up" data-aos-duration="1000">
                    <div class="subtitle">One Platform. Complete Business Growth.</div>
                    <h2>Everything your business needs to grow, <span class="text--primary">powered by AI.</span></h2>
                </div>
            </div>
        </div>
        <div class="row g-3 justify-content-center">
            @php
                $trustItems = [
                    ['icon' => 'bi-globe', 'label' => 'AI Website'],
                    ['icon' => 'bi-megaphone', 'label' => 'AI Marketing'],
                    ['icon' => 'bi-share', 'label' => 'AI Social Media'],
                    ['icon' => 'bi-headset', 'label' => 'AI Customer Support'],
                    ['icon' => 'bi-cart-plus', 'label' => 'AI Sales Assistant'],
                    ['icon' => 'bi-search', 'label' => 'AI SEO'],
                    ['icon' => 'bi-bar-chart', 'label' => 'AI Analytics'],
                    ['icon' => 'bi-whatsapp', 'label' => 'AI WhatsApp'],
                    ['icon' => 'bi-person-gear', 'label' => 'AI Business Advisor'],
                ];
            @endphp
            @foreach ($trustItems as $item)
                <div class="col-lg-4 col-md-6" data-aos="fade-up" data-aos-duration="600" data-aos-delay="{{ $loop->index * 50 }}">
                    <div class="gb-trust-chip">
                        <div class="gb-trust-icon">
                            <i class="bi {{ $item['icon'] }}"></i>
                        </div>
                        <span>{{ $item['label'] }}</span>
                        <i class="bi bi-check-circle-fill gb-trust-check"></i>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>


{{-- ============================================================
    3. WHAT IS GROWTHBOOST?
--============================================================ --}}
<section class="gb-what-section pb-110">
    <div class="container">
        <div class="row align-items-center gy-5">
            <div class="col-lg-5">
                <div class="section-title-one text-start mb-30" data-aos="fade-right" data-aos-duration="1000">
                    <div class="subtitle">What is GrowthBoost?</div>
                    <h2>More than a <span class="text--primary">Website.</span></h2>
                </div>
                <div class="gb-what-comparison" data-aos="fade-up" data-aos-duration="800">
                    <div class="gb-comparison-item gb-comparison-old">
                        <i class="bi bi-x-circle"></i>
                        <span>Most websites simply wait for customers.</span>
                    </div>
                    <div class="gb-comparison-arrow">
                        <i class="bi bi-arrow-down"></i>
                    </div>
                    <div class="gb-comparison-item gb-comparison-new">
                        <i class="bi bi-check-circle-fill"></i>
                        <span>GrowthBoost goes out and finds them.</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-7">
                <div class="i-card gb-what-card" data-aos="fade-left" data-aos-duration="1000">
                    <p class="fs-18">
                        Using artificial intelligence, GrowthBoost continuously markets your business, promotes your products, recommends products to customers, improves your Google rankings, manages social media, answers customer questions, and provides daily business recommendations—all automatically.
                    </p>
                    <div class="gb-what-cta mt-30">
                        <i class="bi bi-people"></i>
                        <span>Think of it as hiring an entire digital team that works for your business <strong>24 hours a day.</strong></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    4. HOW IT WORKS
--============================================================ --}}
<section class="gb-how-section pb-110">
    <div class="container">
        <div class="row justify-content-center mb-60">
            <div class="col-lg-6">
                <div class="section-title-one text-center" data-aos="fade-up" data-aos-duration="1000">
                    <div class="subtitle">How It Works</div>
                    <h2>Three Simple <span class="text--primary">Steps</span></h2>
                </div>
            </div>
        </div>
        <div class="row g-4">
            {{-- Step 1 --}}
            <div class="col-lg-4 col-md-6" data-aos="fade-up" data-aos-duration="800">
                <div class="gb-step-card">
                    <div class="gb-step-number">01</div>
                    <div class="gb-step-icon">
                        <i class="bi bi-code-slash"></i>
                    </div>
                    <h4>We Build Your AI Website</h4>
                    <p>Every business receives a professionally designed website optimized for search engines, speed, mobile devices, and conversions.</p>
                </div>
            </div>
            {{-- Step 2 --}}
            <div class="col-lg-4 col-md-6" data-aos="fade-up" data-aos-duration="800" data-aos-delay="150">
                <div class="gb-step-card">
                    <div class="gb-step-number">02</div>
                    <div class="gb-step-icon">
                        <i class="bi bi-diagram-3"></i>
                    </div>
                    <h4>We Connect Everything</h4>
                    <p>We integrate your entire business ecosystem so everything works together seamlessly.</p>
                    <div class="gb-step-tags">
                        <span>Website</span>
                        <span>WhatsApp Business</span>
                        <span>Facebook</span>
                        <span>Instagram</span>
                        <span>TikTok</span>
                        <span>Google Business Profile</span>
                        <span>Payment Gateway</span>
                        <span>AI Workers</span>
                    </div>
                </div>
            </div>
            {{-- Step 3 --}}
            <div class="col-lg-4 col-md-6" data-aos="fade-up" data-aos-duration="800" data-aos-delay="300">
                <div class="gb-step-card">
                    <div class="gb-step-number">03</div>
                    <div class="gb-step-icon">
                        <i class="bi bi-robot"></i>
                    </div>
                    <h4>Your AI Starts Working</h4>
                    <p>Immediately after setup, your AI team begins marketing your business automatically.</p>
                    <div class="gb-step-live">
                        <span class="gb-pulse-dot"></span>
                        <span class="text--success fw-bold">AI is now live</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    6. YOUR AI IN ACTION
--============================================================ --}}
<section class="gb-ai-action-section pb-110">
    <div class="container">
        <div class="row justify-content-center mb-60">
            <div class="col-lg-6 order-lg-1" data-aos="fade-right" data-aos-duration="1000">
                <img src="{{ asset('images/growthboost-ai-team.png') }}" alt="GrowthBoost AI Team Dashboard" class="img-fluid rounded-3 shadow-sm w-100">
            </div>
            <div class="col-lg-6 order-lg-2" data-aos="fade-left" data-aos-duration="1000">
                <div class="section-title-one text-center text-lg-start mb-30" data-aos="fade-up" data-aos-duration="1000">
                    <div class="subtitle">Your AI in Action</div>
                    <h2>Your AI <span class="text--primary">Never Sleeps</span></h2>
                    <p>Every day, your AI team works behind the scenes to grow your business.</p>
                </div>

                @php
                    $aiWorkers = [
                        [
                            'icon' => 'bi-megaphone',
                            'title' => 'AI Marketing Manager',
                            'color' => 'primary',
                            'intro' => 'Creates content automatically across all platforms.',
                            'items' => ['Facebook Posts', 'Instagram Posts', 'Instagram Reels', 'Stories', 'TikTok Content', 'Google Business Posts', 'Blog Articles', 'Email Campaigns', 'WhatsApp Campaigns'],
                        ],
                        [
                            'icon' => 'bi-search',
                            'title' => 'SEO AI',
                            'color' => 'success',
                            'intro' => 'Optimizes every product for search engines.',
                            'items' => ['SEO Titles', 'Meta Descriptions', 'Keywords', 'Schema Markup', 'Internal Links', 'Blog Articles', 'Google-ready product pages'],
                        ],
                        [
                            'icon' => 'bi-cart-plus',
                            'title' => 'Sales AI',
                            'color' => 'warning',
                            'intro' => 'Studies customer behaviour and drives more revenue.',
                            'items' => ['Upsells products', 'Cross-sells', 'Bundles products', 'Recommends products', 'Suggests discounts', 'Predicts buying behaviour'],
                        ],
                    ]
                @endphp

                <div class="row g-3" data-aos="fade-up" data-aos-duration="800">
                    @foreach ($aiWorkers as $worker)
                        <div class="col-12" data-aos="fade-up" data-aos-duration="600" data-aos-delay="{{ $loop->index * 100 }}">
                            <div class="gb-ai-worker-card gb-worker-{{ $worker['color'] }} border-0 shadow-sm">
                                <div class="gb-worker-header">
                                    <div class="gb-worker-icon">
                                        <i class="bi {{ $worker['icon'] }}"></i>
                                    </div>
                                    <div>
                                        <h6 class="mb-1">{{ $worker['title'] }}</h6>
                                        <p class="mb-0 text--light small">{{ $worker['intro'] }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        @php
            $aiWorkersFull = [
                [
                    'icon' => 'bi-headset',
                    'title' => 'Customer Support AI',
                    'color' => 'info',
                    'intro' => 'Answers customer questions and provides support 24/7.',
                    'items' => ['Answers product questions', 'Provides product recommendations', 'Shares product links', 'Tracks conversations', 'Learns customer preferences', 'Available 24/7'],
                ],
                [
                    'icon' => 'bi-whatsapp',
                    'title' => 'WhatsApp AI',
                    'color' => 'success',
                    'intro' => 'Responds to customers and sends automated messages.',
                    'items' => ['Order Updates', 'New Stock Alerts', 'Promotional Campaigns', 'Abandoned Cart Recovery', 'Product Recommendations', 'Reorder Reminders', 'Customer Follow-ups'],
                ],
                [
                    'icon' => 'bi-box-seam',
                    'title' => 'Inventory AI',
                    'color' => 'warning',
                    'intro' => 'Monitors inventory and predicts demand.',
                    'items' => ['Monitors inventory', 'Predicts demand', 'Identifies slow-moving products', 'Suggests promotions', 'Warns before stock runs out'],
                ],
                [
                    'icon' => 'bi-clipboard-data',
                    'title' => 'Business Advisor AI',
                    'color' => 'primary',
                    'intro' => 'Every morning your AI tells you what to do.',
                    'items' => ['What to post today', 'What products are trending', 'Where sales are dropping', 'Who to target', 'What campaign to run', 'What products need discounts', 'What opportunities exist today'],
                ],
                [
                    'icon' => 'bi-cpu',
                    'title' => 'Learning AI',
                    'color' => 'info',
                    'intro' => 'Continuously studies your business to become smarter.',
                    'items' => ['Sales', 'Customer behaviour', 'Marketing performance', 'Website traffic', 'Conversions', 'Product popularity', 'Campaign success'],
                ],
            ]
        @endphp

        <div class="row g-4" data-aos="fade-up" data-aos-duration="1000" data-aos-delay="300">
            @foreach ($aiWorkersFull as $worker)
                <div class="col-lg-4 col-md-6" data-aos="fade-up" data-aos-duration="600">
                    <div class="gb-ai-worker-card gb-worker-{{ $worker['color'] }} h-100 border-0 shadow-sm">
                        <div class="gb-worker-header">
                            <div class="gb-worker-icon">
                                <i class="bi {{ $worker['icon'] }}"></i>
                            </div>
                            <div>
                                <h6 class="mb-1">{{ $worker['title'] }}</h6>
                                <p class="mb-0 text--light small">{{ $worker['intro'] }}</p>
                            </div>
                        </div>
                        <div class="gb-worker-items">
                            @foreach (array_slice($worker['items'], 0, 4) as $item)
                                <span class="gb-worker-tag">
                                    <i class="bi bi-check2"></i>
                                    {{ $item }}
                                </span>
                            @endforeach
                            @if (count($worker['items']) > 4)
                                <span class="gb-worker-tag text--light">
                                    <i class="bi bi-plus"></i> +{{ count($worker['items']) - 4 }} more
                                </span>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>


{{-- ============================================================
    6. EVENT AUTOMATION (SLE)
--============================================================ --}}
<section class="gb-sle-section pb-110">
    <div class="container">
        <div class="row justify-content-center mb-60">
            <div class="col-lg-7">
                <div class="section-title-one text-center" data-aos="fade-up" data-aos-duration="1000">
                    <div class="subtitle">Event Automation (SLE)</div>
                    <h2>GrowthBoost uses <span class="text--primary">Smart Logic Engine</span> to automate business events.</h2>
                </div>
            </div>
        </div>

        {{-- Flow Diagram --}}
        <div class="gb-sle-flow" data-aos="zoom-in" data-aos-duration="1000">
            <div class="gb-sle-step gb-sle-trigger">
                <i class="bi bi-cart-x"></i>
                <span>Customer abandons cart</span>
            </div>
            <div class="gb-sle-arrow"><i class="bi bi-arrow-down"></i></div>
            <div class="gb-sle-step gb-sle-action">
                <i class="bi bi-whatsapp"></i>
                <span>AI sends WhatsApp reminder</span>
            </div>
            <div class="gb-sle-arrow"><i class="bi bi-arrow-down"></i></div>
            <div class="gb-sle-step gb-sle-wait">
                <i class="bi bi-hourglass-split"></i>
                <span>Customer still doesn't buy</span>
            </div>
            <div class="gb-sle-arrow"><i class="bi bi-arrow-down"></i></div>
            <div class="gb-sle-step gb-sle-discount">
                <i class="bi bi-tag"></i>
                <span>AI sends discount offer</span>
            </div>
            <div class="gb-sle-arrow"><i class="bi bi-arrow-down"></i></div>
            <div class="gb-sle-step gb-sle-success">
                <i class="bi bi-cart-check"></i>
                <span>Customer buys!</span>
            </div>
            <div class="gb-sle-arrow"><i class="bi bi-arrow-down"></i></div>
            <div class="gb-sle-step gb-sle-upsell">
                <i class="bi bi-gift"></i>
                <span>AI recommends complementary products</span>
            </div>
            <div class="gb-sle-arrow"><i class="bi bi-arrow-down"></i></div>
            <div class="gb-sle-step gb-sle-followup">
                <i class="bi bi-calendar-check"></i>
                <span>Customer receives follow-up after 7 days</span>
            </div>
        </div>

        <div class="text-center mt-30" data-aos="fade-up" data-aos-duration="800">
            <p class="fs-20 fw-bold text--primary">Everything happens automatically.</p>
        </div>

        {{-- Other Automations --}}
        <div class="gb-sle-automations mt-60" data-aos="fade-up" data-aos-duration="1000">
            <h4 class="text-center mb-30">Other automations include:</h4>
            <div class="row g-2 justify-content-center">
                @php
                    $automations = [
                        'New stock alerts', 'Low inventory warnings', 'Birthday promotions',
                        'Repeat purchase reminders', 'Flash sale campaigns', 'Price drop notifications',
                        'Review requests', 'Loyalty rewards', 'Referral campaigns', 'Seasonal promotions',
                    ];
                @endphp
                @foreach ($automations as $auto)
                    <div class="col-lg-3 col-md-4 col-sm-6">
                        <div class="gb-automation-pill">
                            <i class="bi bi-lightning-charge"></i>
                            <span>{{ $auto }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    7. GROWTH NETWORK
--============================================================ --}}
<section class="gb-network-section pb-110">
    <div class="container">
        <div class="row align-items-center gy-5 mb-60" data-aos="fade-up" data-aos-duration="1000">
            <div class="col-lg-5 order-lg-1" data-aos="fade-right" data-aos-duration="1000">
                <img src="{{ asset('images/growthboost-network.jpg') }}" alt="GrowthBoost Network & Growth Pods" class="img-fluid rounded-3 shadow-sm w-100">
            </div>
            <div class="col-lg-7 order-lg-2" data-aos="fade-left" data-aos-duration="1000">
                <div class="section-title-one text-start mb-30">
                    <div class="subtitle">Growth Network</div>
                    <h2>You're Never <span class="text--primary">Growing Alone</span></h2>
                    <p>GrowthBoost connects your business to a powerful network of merchants.</p>
                </div>

                <div class="row g-4 mb-60">
                    <div class="col-lg-3 col-md-6" data-aos="fade-up" data-aos-duration="600">
                        <div class="gb-network-feature">
                            <i class="bi bi-search-heart"></i>
                            <span>Discover new businesses</span>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6" data-aos="fade-up" data-aos-duration="600" data-aos-delay="100">
                        <div class="gb-network-feature">
                            <i class="bi bi-people"></i>
                            <span>Collaborate on campaigns</span>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6" data-aos="fade-up" data-aos-duration="600" data-aos-delay="200">
                        <div class="gb-network-feature">
                            <i class="bi bi-share"></i>
                            <span>Share audiences</span>
                        </div>
                    </div>
                    <div class="col-lg-3 col-md-6" data-aos="fade-up" data-aos-duration="600" data-aos-delay="300">
                        <div class="gb-network-feature">
                            <i class="bi bi-trophy"></i>
                            <span>Learn from industry leaders</span>
                        </div>
                    </div>
                </div>

                @php
                    $pods = ['Fashion', 'Restaurants', 'Supermarkets', 'Pharmacies', 'Electronics', 'Furniture', 'Beauty', 'Services'];
                @endphp
                <div class="gb-pods-wrapper mb-30" data-aos="fade-up" data-aos-duration="1000">
                    <div class="section-title-two text-center mb-30">
                        <h3><i class="bi bi-people-fill text--primary"></i> Growth Pods</h3>
                        <p>Join industry-specific communities.</p>
                    </div>
                    <div class="row g-3 justify-content-center">
                        @foreach ($pods as $pod)
                            <div class="col-lg-3 col-md-4 col-sm-6">
                                <div class="gb-pod-card">
                                    <i class="bi bi-hash"></i>
                                    <span>{{ $pod }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="text-center mt-30">
                        <p class="fs-15 text--light">Inside every pod you can: Share ideas · Promote products · Learn best practices · Collaborate · Network · Run campaigns together</p>
                    </div>
                </div>

                {{-- AI BUSINESS MATCHING --}}
                <div class="row align-items-center gy-4" data-aos="fade-up" data-aos-duration="1000">
                    <div class="col-lg-5" data-aos="fade-right" data-aos-duration="1000">
                        <div class="section-title-one text-start">
                            <div class="subtitle">AI Business Matching</div>
                            <h2>GrowthBoost finds businesses that <span class="text--primary">complement yours.</span></h2>
                        </div>
                    </div>
                    <div class="col-lg-7" data-aos="fade-left" data-aos-duration="1000">
                        <div class="i-card gb-matching-card">
                            <p class="fs-18 mb-20">A fashion boutique may be matched with:</p>
                            <div class="gb-matching-tags">
                                <span class="gb-match-tag"><i class="bi bi-bag"></i> A shoe store</span>
                                <span class="gb-match-tag"><i class="bi bi-scissors"></i> A beauty salon</span>
                                <span class="gb-match-tag"><i class="bi bi-camera"></i> A photographer</span>
                                <span class="gb-match-tag"><i class="bi bi-brush"></i> A makeup artist</span>
                                <span class="gb-match-tag"><i class="bi bi-star"></i> An influencer</span>
                            </div>
                            <p class="mt-20 text--primary fw-bold">Launch joint campaigns and reach more customers together.</p>
                        </div>
                    </div>
                </div>

                {{-- GROWTH EXCHANGE --}}
                <div class="row g-4 mb-40" data-aos="fade-up" data-aos-duration="1000">
                    <div class="col-lg-12">
                        <div class="section-title-two text-center mb-30">
                            <h3><i class="bi bi-arrow-left-right text--primary"></i> Growth Exchange</h3>
                        </div>
                        <div class="row g-3 justify-content-center">
                            @php
                                $exchange = ['Cross-promote businesses', 'Exchange audiences', 'Bundle products', 'Refer customers', 'Run affiliate campaigns', 'Build strategic partnerships'];
                            @endphp
                            @foreach ($exchange as $item)
                                <div class="col-lg-4 col-md-6">
                                    <div class="gb-exchange-item">
                                        <i class="bi bi-check-circle-fill"></i>
                                        <span>{{ $item }}</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- JOINT AI CAMPAIGNS --}}
                <div class="row align-items-center gy-4" data-aos="fade-up" data-aos-duration="1000">
                    <div class="col-lg-12">
                        <div class="i-card gb-joint-campaign-card">
                            <div class="section-title-two text-center mb-30">
                                <h3><i class="bi bi-megaphone-fill text--primary"></i> Joint AI Campaigns</h3>
                                <p>Launch campaigns with other businesses. Every participant contributes equally.</p>
                            </div>
                            <div class="row g-3">
                                @php
                                    $campaignItems = ['Social media content', 'Videos', 'SEO content', 'Blog articles', 'Ads', 'Campaign scheduling', 'Performance reports'];
                                @endphp
                                @foreach ($campaignItems as $item)
                                    <div class="col-lg-4 col-md-6">
                                        <div class="gb-campaign-item">
                                            <i class="bi bi-stars"></i>
                                            <span>{{ $item }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <div class="text-center mt-30">
                                <p class="fs-20 fw-bold">One campaign. Multiple businesses. <span class="text--primary">Massive reach.</span></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    8. YOUR BUSINESS DASHBOARD
--============================================================ --}}
<section class="gb-dashboard-section pb-110">
    <div class="container">
        <div class="row align-items-center gy-5 mb-60" data-aos="fade-up" data-aos-duration="1000">
            <div class="col-lg-6" data-aos="fade-right" data-aos-duration="1000">
                <img src="{{ asset('images/growthboost-platform.jpg') }}" alt="Business Dashboard Overview" class="img-fluid rounded-3 shadow-sm w-100">
            </div>
            <div class="col-lg-6" data-aos="fade-left" data-aos-duration="1000">
                <div class="section-title-one text-start mb-30" data-aos="fade-up" data-aos-duration="1000">
                    <div class="subtitle">Your Business Dashboard</div>
                    <h2>Wake up every morning to a <span class="text--primary">clear action plan.</span></h2>
                </div>
                <div class="i-card gb-dashboard-card" data-aos="fade-up" data-aos-duration="800">
                    <div class="gb-dashboard-header">
                        <div class="gb-dashboard-greeting">
                            <i class="bi bi-sun"></i>
                            <span>Good morning!</span>
                        </div>
                        <span class="gb-dashboard-date">Your Daily Briefing</span>
                    </div>
                    <div class="gb-dashboard-body">
                        <p class="gb-dashboard-intro">Your AI found <strong class="text--primary">5 opportunities</strong> to grow your business today.</p>
                        <div class="gb-dashboard-list">
                            <div class="gb-dashboard-item">
                                <i class="bi bi-trend-up text--success"></i>
                                <span>Social media engagement up 24%</span>
                            </div>
                            <div class="gb-dashboard-item">
                                <i class="bi bi-graph-up text--success"></i>
                                <span>New keyword rankings: +15 terms</span>
                            </div>
                            <div class="gb-dashboard-item">
                                <i class="bi bi-bell text--warning"></i>
                                <span>Low stock alert: 3 items</span>
                            </div>
                            <div class="gb-dashboard-item">
                                <i class="bi bi-robot text--primary"></i>
                                <span>AI scheduled 4 posts for today</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    9. SETUP & ONBOARDING
--============================================================ --}}
<section class="gb-setup-section pb-110">
    <div class="container">
        <div class="row align-items-center gy-5 mb-60" data-aos="fade-up" data-aos-duration="1000">
            <div class="col-lg-5 order-lg-1" data-aos="fade-right" data-aos-duration="1000">
                <img src="{{ asset('images/growthboost-setup.jpg') }}" alt="GrowthBoost Setup Process" class="img-fluid rounded-3 shadow-sm w-100">
            </div>
            <div class="col-lg-7 order-lg-2" data-aos="fade-left" data-aos-duration="1000">
                <div class="section-title-one text-start mb-30" data-aos="fade-up" data-aos-duration="1000">
                    <div class="subtitle">Setup & Onboarding</div>
                    <h2>We take care of <span class="text--primary">everything.</span></h2>
                </div>
                <div class="row g-3" data-aos="fade-up" data-aos-duration="1000">
                    @php
                        $setupSteps = [
                            ['icon' => 'bi-code-slash', 'label' => 'Builds your website'],
                            ['icon' => 'bi-globe', 'label' => 'Connects your domain'],
                            ['icon' => 'bi-bag', 'label' => 'Sets up your online store'],
                            ['icon' => 'bi-credit-card', 'label' => 'Configures payment gateways'],
                        ];
                    @endphp
                    @foreach ($setupSteps as $step)
                        <div class="col-6 col-md-3">
                            <div class="gb-setup-item text-center p-3 border rounded-3 shadow-sm">
                                <div class="gb-setup-icon">
                                    <i class="bi {{ $step['icon'] }} fs-2 text--primary"></i>
                                </div>
                                <span class="fs-12">{{ $step['label'] }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-40" data-aos="fade-up" data-aos-duration="1000" data-aos-delay="400">
                    <p class="text--light mb-0">Fully managed setup completed in 24 hours</p>
                </div>
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    10. WHO IS GROWTHBOOST FOR?
--============================================================ --}}
<section class="gb-audience-section pb-110">
    <div class="container">
        <div class="row align-items-center gy-5 mb-60" data-aos="fade-up" data-aos-duration="1000">
            <div class="col-lg-7 order-lg-1" data-aos="fade-right" data-aos-duration="1000">
                <img src="{{ asset('images/growthboost-dashboard.png') }}" alt="GrowthBoost for Different Business Types" class="img-fluid rounded-3 shadow-sm w-100">
            </div>
            <div class="col-lg-5 order-lg-2" data-aos="fade-left" data-aos-duration="1000">
                <div class="section-title-one text-start mb-30" data-aos="fade-up" data-aos-duration="1000">
                    <div class="subtitle">Who is GrowthBoost For?</div>
                    <h2>Perfect for <span class="text--primary">Any Business</span></h2>
                </div>
                <div class="row g-3" data-aos="fade-up" data-aos-duration="1000">
                    @php
                        $audiences = [
                            ['icon' => 'bi-bag-heart', 'label' => 'Fashion Stores'],
                            ['icon' => 'bi-cup-hot', 'label' => 'Restaurants'],
                            ['icon' => 'bi-shop', 'label' => 'Supermarkets'],
                            ['icon' => 'bi-capsule', 'label' => 'Pharmacies'],
                        ];
                    @endphp
                    @foreach ($audiences as $audience)
                        <div class="col-6 col-md-3">
                            <div class="gb-audience-card text-center p-3 border rounded-3 shadow-sm">
                                <i class="bi {{ $audience['icon'] }} fs-2 text--primary"></i>
                                <span class="fs-12">{{ $audience['label'] }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-30 text-center" data-aos="fade-up" data-aos-duration="600">
                    <p class="fs-18 fw-bold text--primary">Any business that wants more customers.</p>
                </div>
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    11. WHY GROWTHBOOST?
--============================================================ --}}
<section class="gb-why-section pb-110">
    <div class="container">
        <div class="row align-items-center gy-5 mb-60" data-aos="fade-up" data-aos-duration="1000">
            <div class="col-lg-5 order-lg-1" data-aos="fade-right" data-aos-duration="1000">
                <img src="{{ asset('images/growthboost-setup.jpg') }}" alt="Why GrowthBoost Features" class="img-fluid rounded-3 shadow-sm w-100">
            </div>
            <div class="col-lg-7 order-lg-2" data-aos="fade-left" data-aos-duration="1000">
                <div class="section-title-one text-start mb-30" data-aos="fade-up" data-aos-duration="1000">
                    <div class="subtitle">Why GrowthBoost?</div>
                    <h2>Unlike ordinary websites... <span class="text--primary">GrowthBoost works every day</span> to grow your business.</h2>
                </div>
                <div class="row g-2 justify-content-center" data-aos="fade-up" data-aos-duration="1000">
                    @php
                        $whyItems = [
                            'AI-powered website', 'AI marketing', 'AI customer support', 'AI recommendations',
                            'AI SEO', 'AI social media', 'AI WhatsApp', 'AI analytics',
                        ];
                    @endphp
                    @foreach ($whyItems as $item)
                        <div class="col-6 col-md-3">
                            <div class="gb-why-item d-flex flex-column align-items-center text-center p-3 border rounded-3 shadow-sm h-100">
                                <i class="bi bi-check-circle-fill text--primary fs-1 mb-2"></i>
                                <span class="fs-12">{{ $item }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="text-center mt-30" data-aos="fade-up" data-aos-duration="600">
                    <p class="fs-18 fw-bold text--primary">24/7 automation that actually grows your business.</p>
                </div>
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    12. A DAY IN THE LIFE OF YOUR AI
--============================================================ --}}
<section class="gb-day-section pb-110">
    <div class="container">
        <div class="row justify-content-center mb-60">
            <div class="col-lg-8">
                <div class="section-title-one text-center" data-aos="fade-up" data-aos-duration="1000">
                    <div class="subtitle">A Day in the Life of Your AI</div>
                    <h2>Your Business Never Sleeps... <span class="text--primary">Neither Does Your AI.</span></h2>
                    <p>While you're focused on running your business—or even sleeping—GrowthBoost AI is continuously working behind the scenes to attract customers, increase sales, improve visibility, and automate daily business tasks.</p>
                </div>
            </div>
        </div>

        @php
            $timeline = [
                [
                    'time' => '6:00 AM', 'icon' => 'bi-sunrise', 'title' => 'Business Intelligence Check',
                    'desc' => 'Before your day begins, your AI analyzes everything that happened overnight.',
                    'items' => ['Reviews yesterday\'s sales', 'Identifies best-selling products', 'Detects slow-moving inventory', 'Monitors website traffic', 'Checks Google search rankings', 'Reviews social media performance', 'Predicts today\'s sales opportunities'],
                    'result' => 'Your AI prepares a personalized action plan before you wake up.',
                ],
                [
                    'time' => '7:30 AM', 'icon' => 'bi-clipboard-check', 'title' => 'Your Daily Business Briefing',
                    'desc' => 'You receive a simple report on your dashboard or WhatsApp.',
                    'items' => ['Running shoes are trending in Lagos', 'Restock Product X within 3 days', 'Launch a Weekend Fitness Campaign', 'Follow up with 5 customers who abandoned their carts', 'Your SEO score increased by 8%', 'Estimated revenue opportunity: ₦185,000'],
                    'result' => null,
                ],
                [
                    'time' => '8:00 AM', 'icon' => 'bi-camera', 'title' => 'AI Creates Today\'s Content',
                    'desc' => 'Your AI generates marketing content automatically.',
                    'items' => ['Instagram Posts', 'Instagram Reels', 'Facebook Posts', 'Facebook Stories', 'TikTok Content', 'WhatsApp Status', 'Google Business Posts', 'Blog Articles', 'Email Campaigns'],
                    'result' => 'Every post is optimized with AI-generated captions, keywords, hashtags, and calls to action.',
                ],
                [
                    'time' => '9:30 AM', 'icon' => 'bi-search', 'title' => 'AI Optimizes Your Website',
                    'desc' => 'GrowthBoost improves your visibility on search engines.',
                    'items' => ['Optimizes product pages', 'Improves SEO titles', 'Updates meta descriptions', 'Adds structured data', 'Creates internal links', 'Publishes SEO blog articles', 'Improves product descriptions'],
                    'result' => 'Your website becomes easier to discover on Google.',
                ],
                [
                    'time' => '11:00 AM', 'icon' => 'bi-eye', 'title' => 'AI Watches Customer Behaviour',
                    'desc' => 'As customers browse your website, your AI analyzes their activity in real time.',
                    'items' => ['Frequently viewed products', 'Products added to cart', 'Abandoned carts', 'Repeat visitors', 'Popular searches', 'Purchase intent'],
                    'result' => 'Then it decides the best action to take.',
                ],
                [
                    'time' => '12:30 PM', 'icon' => 'bi-chat-dots', 'title' => 'AI Talks to Customers',
                    'desc' => 'Your AI Customer Assistant is available 24/7.',
                    'items' => ['Answer product questions', 'Recommend products', 'Share product links', 'Help customers place orders', 'Suggest alternatives', 'Provide delivery information', 'Escalate complex conversations to your team'],
                    'result' => null,
                ],
                [
                    'time' => '2:00 PM', 'icon' => 'bi-lightning-charge', 'title' => 'Smart Logic Engine (SLE) Takes Action',
                    'desc' => 'Your AI continuously reacts to business events.',
                    'items' => ['Customer abandons cart → AI waits 30 minutes', 'Sends a personalized WhatsApp reminder', 'If no purchase → Offers a limited-time discount', 'If customer buys → AI recommends complementary products', 'Schedules a follow-up message after delivery'],
                    'result' => 'This all happens automatically.',
                ],
                [
                    'time' => '3:30 PM', 'icon' => 'bi-people', 'title' => 'Growth Network Goes to Work',
                    'desc' => 'Your AI searches for new opportunities within the GrowthBoost ecosystem.',
                    'items' => ['Recommend businesses to collaborate with', 'Suggest Growth Pods to join', 'Match you with complementary businesses', 'Invite you to Joint Campaigns', 'Recommend cross-promotions', 'Discover trending products and hashtags'],
                    'result' => 'Your business becomes part of a powerful network instead of growing alone.',
                ],
                [
                    'time' => '4:30 PM', 'icon' => 'bi-graph-up-arrow', 'title' => 'Campaign Optimization',
                    'desc' => 'Throughout the day, your AI monitors campaign performance.',
                    'items' => ['Reach', 'Engagement', 'Clicks', 'Website visits', 'Sales', 'Return on investment'],
                    'result' => 'If performance drops, the AI recommends changes or prepares a better version for your approval.',
                ],
                [
                    'time' => '6:00 PM', 'icon' => 'bi-box-seam', 'title' => 'Inventory & Sales Monitoring',
                    'desc' => 'Your AI reviews inventory levels and sales performance.',
                    'items' => ['Stock is running low', 'Products aren\'t selling', 'Prices need adjustment', 'Bundles should be created', 'New opportunities are identified'],
                    'result' => null,
                ],
                [
                    'time' => '8:00 PM', 'icon' => 'bi-cpu', 'title' => 'Learning & Improvement',
                    'desc' => 'Every action is analyzed. Your AI learns from:',
                    'items' => ['Customer behaviour', 'Sales performance', 'Website activity', 'Marketing campaigns', 'Social media engagement', 'Search trends', 'Recommendation success'],
                    'result' => 'The more your business grows, the smarter your AI becomes.',
                ],
                [
                    'time' => '11:00 PM', 'icon' => 'bi-moon-stars', 'title' => 'Tomorrow\'s Strategy Begins',
                    'desc' => 'While you sleep... GrowthBoost AI is already preparing for tomorrow.',
                    'items' => ['Generates new content', 'Plans campaigns', 'Updates SEO', 'Builds tomorrow\'s task list', 'Predicts sales', 'Identifies new growth opportunities', 'Prepares recommendations waiting for you in the morning'],
                    'result' => 'Your business continues growing—even when you\'re offline.',
                ],
            ];
        @endphp

        <div class="gb-timeline">
            @foreach ($timeline as $event)
                <div class="gb-timeline-item" data-aos="fade-up" data-aos-duration="800">
                    <div class="gb-timeline-time">
                        <i class="bi {{ $event['icon'] }}"></i>
                        <span>{{ $event['time'] }}</span>
                    </div>
                    <div class="gb-timeline-content">
                        <h4>{{ $event['title'] }}</h4>
                        <p class="gb-timeline-desc">{{ $event['desc'] }}</p>
                        <div class="gb-timeline-items">
                            @foreach ($event['items'] as $item)
                                <div class="gb-timeline-list-item">
                                    <i class="bi bi-check2"></i>
                                    <span>{!! $item !!}</span>
                                </div>
                            @endforeach
                        </div>
                        @if ($event['result'])
                            <div class="gb-timeline-result">
                                <i class="bi bi-stars"></i>
                                <span>{!! $event['result'] !!}</span>
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>


{{-- ============================================================
    13. THE RESULT
--============================================================ --}}
<section class="gb-result-section pb-110">
    <div class="container">
        <div class="row align-items-center gy-5 mb-60" data-aos="fade-up" data-aos-duration="1000">
            <div class="col-lg-7 order-lg-1" data-aos="fade-right" data-aos-duration="1000">
                <img src="{{ asset('images/growthboost-platform.jpg') }}" alt="Your Business Dashboard Result" class="img-fluid rounded-3 shadow-sm w-100">
            </div>
            <div class="col-lg-5 order-lg-2" data-aos="fade-left" data-aos-duration="1000">
                <div class="section-title-one text-start mb-30">
                    <div class="subtitle">The Result</div>
                    <h2>Every single day, your AI is working as your...</h2>
                </div>
                <div class="row g-2" data-aos="fade-up" data-aos-duration="1000">
                    @php
                        $roles = [
                            ['icon' => 'bi-person-briefcase', 'label' => 'Business Consultant'],
                            ['icon' => 'bi-graph-up-arrow', 'label' => 'Marketing Manager'],
                            ['icon' => 'bi-cart-plus', 'label' => 'Sales Assistant'],
                            ['icon' => 'bi-share', 'label' => 'Social Media Manager'],
                        ];
                    @endphp
                    @foreach ($roles as $role)
                        <div class="col-6 col-md-3">
                            <div class="gb-role-card d-flex flex-column align-items-center text-center p-3 border rounded-3 shadow-sm h-100">
                                <i class="bi {{ $role['icon'] }} fs-2 text--primary mb-2"></i>
                                <span class="fs-12">{{ $role['label'] }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="text-center mt-30" data-aos="fade-up" data-aos-duration="600">
                    <p class="fs-18">All working together to help your business <strong class="text--primary">attract more customers, increase sales, and grow consistently.</strong></p>
                </div>
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    14. CLOSING MESSAGE
--============================================================ --}}
<section class="gb-closing-section pb-110">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8" data-aos="fade-up" data-aos-duration="1000">
                <div class="gb-closing-card">
                    <div class="gb-closing-icon">
                        <i class="bi bi-sun"></i>
                    </div>
                    <h2>Imagine Waking Up to a Business That's <span class="text--primary">Already Working.</span></h2>
                    <p class="gb-closing-text">
                        Instead of wondering what to post, who to target, or how to get more customers, your AI has already done the hard work.
                    </p>
                    <p class="gb-closing-text">
                        Every morning, you open GrowthBoost and find a clear plan, fresh opportunities, and an AI team that's been working all night to help your business succeed.
                    </p>
                    <p class="gb-closing-tagline">
                        GrowthBoost AI isn't just software. It's your <strong class="text--primary">business growth team</strong>—working 24/7, so you don't have to.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    14B. GET THE APP (PWA install prompt)
--============================================================ --}}
<section class="gb-appinstall-section pb-110" id="get-app">
    <div class="container">
        <div class="row justify-content-center align-items-center gy-5">
            <div class="col-lg-6" data-aos="fade-right" data-aos-duration="1000">
                <div class="gb-appinstall-copy">
                    <span class="fs-14 text--primary fw-bold gb-appinstall-kicker">MOBILE APP</span>
                    <h2 class="gb-appinstall-title">Take GrowthBoost <span class="text--primary">Everywhere.</span></h2>
                    <p class="gb-appinstall-text">
                        Install the GrowthBoost app on your phone &mdash; no app store, no waiting.
                        It installs straight from your browser in seconds, opens full-screen,
                        launches from your home screen, and keeps working when you lose signal.
                    </p>
                    <ul class="gb-appinstall-perks">
                        <li><i class="bi bi-check-circle-fill"></i> One-tap launch from your home screen</li>
                        <li><i class="bi bi-check-circle-fill"></i> Full-screen, app-like experience</li>
                        <li><i class="bi bi-check-circle-fill"></i> Instant load &amp; offline fallback</li>
                        <li><i class="bi bi-check-circle-fill"></i> Always the latest version &mdash; nothing to update</li>
                    </ul>
                    <div class="gb-appinstall-actions">
                        <button type="button" class="i-btn btn--lg btn--primary capsuled" data-gb-pwa-install data-gb-pwa-cta>
                            <i class="bi bi-download"></i> Get the App
                        </button>
                        <span class="gb-appinstall-note">Free &middot; Installs in seconds &middot; Works on iOS &amp; Android</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-5 offset-lg-1" data-aos="fade-left" data-aos-duration="1000">
                <div class="gb-appinstall-phone">
                    <div class="gb-appinstall-phone-notch"></div>
                    <div class="gb-appinstall-screen">
                        <img src="{{ asset('public/pwa/icons/icon-192.png') }}" alt="GrowthBoost app icon" width="84" height="84" class="gb-appinstall-screen-icon" />
                        <div class="gb-appinstall-screen-name">GrowthBoost</div>
                        <div class="gb-appinstall-screen-sub">AI Business Growth Platform</div>
                        <div class="gb-appinstall-screen-grid">
                            <span><i class="bi bi-house-fill"></i> Home</span>
                            <span><i class="bi bi-plus-lg"></i> Create</span>
                            <span><i class="bi bi-people-fill"></i> Community</span>
                            <span><i class="bi bi-shop-window"></i> Store</span>
                        </div>
                    </div>
                    <div class="gb-appinstall-homescreen">
                        <img src="{{ asset('public/pwa/icons/icon-96.png') }}" alt="" width="48" height="48" />
                        <em>Home screen</em>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>


{{-- ============================================================
    15. FINAL CTA
--============================================================ --}}
<section class="gb-final-cta-section pb-110" id="final-cta">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8" data-aos="zoom-in" data-aos-duration="1000">
                <div class="gb-final-cta-card">
                    <div class="gb-cta-glow"></div>
                    <h2>Your Next Customer Is <span class="text--primary">Already Looking Online.</span></h2>
                    <p class="gb-cta-text">
                        Don't settle for a website that simply exists.
                    </p>
                    <p class="gb-cta-text">
                        Choose an AI-powered growth platform that actively markets your business, finds new customers, automates your sales and marketing, and helps you grow every single day.
                    </p>
                    <div class="gb-cta-button-wrapper mt-30">
                        <a href="{{ route('auth.register') }}" class="i-btn btn--lg btn--primary capsuled gb-cta-btn">
                            🚀 Start Your AI Business Journey Today
                        </a>
                    </div>
                    <p class="gb-cta-tagline mt-30">
                        <strong>GrowthBoost AI</strong> — Your 24/7 Business Growth Team.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>