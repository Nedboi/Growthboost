<?php

namespace App\Http\Controllers;

use App\Models\Admin\Frontend;
use App\Models\Admin\Menu;
use App\Models\Admin\Page;
use App\Models\Blog;
use App\Models\Package;
use Illuminate\View\View;

class FrontendController extends Controller
{
    public $lastSegment;

    public function __construct()
    {
        $this->lastSegment = collect(request()->segments())->last();

    }

    /**
     * frontend view
     */
    public function home($slug = null): View
    {

        $menu = Menu::default()->first();

        $metaTitle = $menu->meta_title ?? config('app.name', 'GrowthBoost');
        $metaDescription = $menu->meta_description ?? config('app.name', 'GrowthBoost').' - AI-Powered Business Growth Platform';
        $metaKeywords = $menu ? (array) $menu->meta_keywords : [];

        return view('frontend.home', [
            'meta_data' => $this->metaData([
                'title' => $metaTitle,
                'meta_description' => $metaDescription,
                'meta_keywords' => $metaKeywords,
            ]),
            'menu' => $menu,
        ]);
    }

    /**
     * get all blogs
     */
    public function blog(): View
    {

        $blogContent = get_content('content_blog')->first();

        $menu = Menu::where('url', $this->lastSegment)->active()->firstOrfail();

        return view('frontend.blogs', [
            'meta_data' => $this->metaData([
                'title' => $menu->meta_title,
                'meta_description' => $menu->meta_description,
                'meta_keywords' => (array) $menu->meta_keywords,
            ]),

            'blogs' => Blog::search(['title'])
                ->filter(['category:slug'])
                ->paginate(paginateNumber())
                ->appends(request()->all()),

            'menu' => $menu,

            'breadcrumbs' => ['Home' => 'home', 'Blogs' => null],
            'banner' => (object) ['title' => @$blogContent->value->sub_title, 'description' => @$blogContent->value->description],
        ]);
    }

    public function blogDetails(string $slug): View
    {

        $blog = Blog::active()->where('slug', $slug)
            ->firstOrfail();

        $relatedBlogs = Blog::active()
            ->where('category_id', $blog->category_id)
            ->where('id', '!=', $blog->id)
            ->take(6)
            ->get();

        $metaData = [
            'title' => $blog->meta_title,
            'og_image' => imageURL(@$blog->file, 'blog', true),
            'img_size' => config('settings')['file_path']['blog']['size'],
            'meta_description' => $blog->meta_description,
            'meta_keywords' => (array) $blog->meta_keywords,
        ];

        return view('frontend.blog_details', [
            'meta_data' => $this->metaData($metaData),
            'blog' => $blog,
            'related_blogs' => $relatedBlogs,
            'breadcrumbs' => ['Home' => 'home', 'Blogs' => 'blog', $blog->title => null],
            'banner' => (object) ['title' => $blog->title, 'description' => limit_words(strip_tags($blog->description), 100)],
        ]);

    }

    public function plan(): View
    {

        $planContent = get_content('content_plan')->first();

        $menu = Menu::where('url', $this->lastSegment)->active()->firstOrfail();

        return view('frontend.plans', [
            'meta_data' => $this->metaData([
                'title' => $menu->meta_title,
                'meta_description' => $menu->meta_description,
                'meta_keywords' => (array) $menu->meta_keywords,
            ]),
            'menu' => $menu,
            'plans' => Package::active()->get(),
            'breadcrumbs' => ['Home' => 'home', 'Plans' => null],
            'banner' => (object) ['title' => @$planContent->value->sub_title, 'description' => @$planContent->value->description],
        ]);
    }

    public function page(string $slug): View
    {

        $page = Page::active()->where('slug', $slug)
            ->firstOrfail();

        $metaData = [
            'title' => $page->meta_title,
            'meta_description' => $page->meta_description,
            'meta_keywords' => (array) $page->meta_keywords,
        ];

        return view('frontend.page', [
            'meta_data' => $this->metaData($metaData),
            'page' => $page,
            'breadcrumbs' => ['Home' => 'home', $page->title => null],
            'banner' => (object) ['title' => $page->title, 'description' => limit_words(strip_tags($page->description), 100)],
        ]);
    }

    public function integration(string $slug, string $uid): View
    {

        $section = Frontend::active()->where('uid', $uid)
            ->firstOrfail();

        return view('frontend.integration', [
            'meta_data' => $this->metaData(['title' => $section->value->title]),
            'section' => $section,
            'breadcrumbs' => ['Home' => 'home', $section->value->title => null],
            'banner' => (object) ['title' => @$section->value->title, 'description' => limit_words(strip_tags(@$section->value->short_description), 100)],
        ]);
    }

    public function service(string $slug, string $uid): View
    {
        $service = Frontend::active()->where('uid', $uid)->firstOrfail();

        return view('frontend.service', [
            'meta_data' => $this->metaData(['title' => $service->value->title]),
            'service' => $service,
            'breadcrumbs' => ['Home' => 'home', $service->value->title => null],
            'banner' => (object) ['title' => @$service->value->title, 'description' => limit_words(strip_tags(@$service->value->description), 100)],
        ]);
    }

    /**
     * Data Deletion Instructions page (required for Facebook App Review / GDPR).
     */
    public function dataDeletion(): View
    {
        $metaData = [
            'title' => 'Data Deletion Instructions',
            'meta_description' => 'How to request deletion of your personal data from GrowthBoost, including WhatsApp conversations, AI-assisted responses, and account information.',
            'meta_keywords' => ['data deletion', 'privacy', 'GDPR', 'WhatsApp', 'account deletion'],
        ];

        return view('frontend.datadeletion', [
            'meta_data' => $this->metaData($metaData),
            'breadcrumbs' => ['Home' => 'home', 'Data Deletion' => null],
            'banner' => (object) ['title' => 'Data Deletion Instructions', 'description' => 'Learn how to request deletion of your personal data from GrowthBoost.'],
        ]);
    }

    /**
     * Privacy Policy page (required for Facebook App Review / GDPR).
     */
    public function privacyPolicy(): View
    {
        $metaData = [
            'title' => 'Privacy Policy',
            'meta_description' => 'GrowthBoost Privacy Policy - how we collect, use, store, and protect your personal data including WhatsApp conversations and AI-assisted responses.',
            'meta_keywords' => ['privacy policy', 'GDPR', 'data protection', 'WhatsApp', 'GrowthBoost'],
        ];

        return view('frontend.privacy-policy', [
            'meta_data' => $this->metaData($metaData),
            'breadcrumbs' => ['Home' => 'home', 'Privacy Policy' => null],
            'banner' => (object) ['title' => 'Privacy Policy', 'description' => 'How GrowthBoost collects, uses, and protects your personal data.'],
        ]);
    }

    /**
     * Terms of Service page (required for Facebook App Review).
     */
    public function termsOfService(): View
    {
        $metaData = [
            'title' => 'Terms of Service',
            'meta_description' => 'GrowthBoost Terms of Service - terms governing use of the SaaS platform, WhatsApp Business API integration, and AI-assisted features.',
            'meta_keywords' => ['terms of service', 'terms and conditions', 'SaaS', 'WhatsApp', 'GrowthBoost'],
        ];

        return view('frontend.terms-of-service', [
            'meta_data' => $this->metaData($metaData),
            'breadcrumbs' => ['Home' => 'home', 'Terms of Service' => null],
            'banner' => (object) ['title' => 'Terms of Service', 'description' => 'Terms governing your use of GrowthBoost and our WhatsApp Business API integration.'],
        ]);
    }
}
