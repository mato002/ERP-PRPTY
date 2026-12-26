<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Support\Property\PlatformWebsiteContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

final class SuperAdminWebsiteContentController extends Controller
{
    public function index(): View
    {
        return view('superadmin.console.website_content', [
            'content' => PlatformWebsiteContent::all(),
            'sections' => $this->sections(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $current = PlatformWebsiteContent::all();
        $keys = array_keys(PlatformWebsiteContent::defaults());
        $rules = array_fill_keys($keys, ['nullable', 'string', 'max:4000']);
        foreach (['hero_image', 'hero_slide2_image', 'hero_slide3_image', 'walkthrough_poster_url', 'favicon_url', 'logo_url'] as $key) {
            $rules[$key] = ['nullable', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === null || trim((string) $value) === '') return;
                $value = trim((string) $value);
                if (! str_starts_with($value, '/') && ! filter_var($value, FILTER_VALIDATE_URL)) {
                    $fail('Enter a valid absolute URL or a path beginning with /.');
                }
            }];
        }
        foreach (['footer_facebook_url', 'footer_instagram_url', 'footer_linkedin_url', 'footer_tiktok_url'] as $key) {
            $rules[$key] = ['nullable', 'string', 'max:2048', 'url:http,https'];
        }
        $rules['public_font_family'] = ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(PlatformWebsiteContent::publicFontOptions()))];
        $rules['public_font_size'] = ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(PlatformWebsiteContent::publicFontSizeOptions()))];
        $rules['client_logos'] = ['nullable', 'string', 'max:12000', function (string $attribute, mixed $value, \Closure $fail): void {
            foreach (preg_split('/\r\n|\r|\n/', (string) $value) ?: [] as $index => $row) {
                if (trim($row) === '') {
                    continue;
                }
                $parts = array_map('trim', explode('|', $row));
                if (count($parts) < 2 || $parts[0] === '' || strlen($parts[0]) > 160) {
                    $fail('Client logo row '.($index + 1).' must be formatted as Company name | Logo image URL | Optional website URL.');

                    return;
                }
                foreach (array_slice($parts, 1, 2) as $url) {
                    if ($url !== '' && ! str_starts_with($url, '/') && ! filter_var($url, FILTER_VALIDATE_URL)) {
                        $fail('Client logo row '.($index + 1).' contains an invalid URL.');

                        return;
                    }
                }
            }
        }];
        $rules['walkthrough_video_url'] = ['nullable', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === null || trim((string) $value) === '') return;
            $value = trim((string) $value);
            if (! str_starts_with($value, '/') && ! filter_var($value, FILTER_VALIDATE_URL)) {
                $fail('Enter a valid absolute URL or a path beginning with /.');
            }
        }];
        $rules['logo_file'] = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'];
        $rules['favicon_file'] = ['nullable', 'file', 'mimes:ico,jpg,jpeg,png,webp', 'max:2048'];
        $rules['remove_logo'] = ['nullable', 'boolean'];
        $rules['remove_favicon'] = ['nullable', 'boolean'];

        $validated = $request->validate($rules);
        $content = PlatformWebsiteContent::defaults();
        foreach ($content as $key => $default) {
            $content[$key] = trim((string) ($validated[$key] ?? $current[$key] ?? ''));
        }

        $oldLogo = $current['logo_url'] ?? '';
        $oldFavicon = $current['favicon_url'] ?? '';
        if ($request->boolean('remove_logo')) {
            $content['logo_url'] = '';
        } elseif ($request->hasFile('logo_file')) {
            $path = $request->file('logo_file')->store('website', 'public');
            $content['logo_url'] = '/media/public/'.$path;
        }
        if ($request->boolean('remove_favicon')) {
            $content['favicon_url'] = '';
        } elseif ($request->hasFile('favicon_file')) {
            $path = $request->file('favicon_file')->store('website', 'public');
            $content['favicon_url'] = '/media/public/'.$path;
        }

        PlatformWebsiteContent::save($content);
        if ($oldLogo !== $content['logo_url']) {
            $this->deleteStoredWebsiteAsset($oldLogo);
        }
        if ($oldFavicon !== $content['favicon_url']) {
            $this->deleteStoredWebsiteAsset($oldFavicon);
        }

        return redirect()->route('superadmin.website_content')->with('success', 'Public website content saved. Changes are live immediately.');
    }

    private function deleteStoredWebsiteAsset(string $url): void
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        if (! str_starts_with($path, '/media/public/website/') && ! str_starts_with($path, '/storage/website/')) {
            return;
        }

        $diskPath = str_starts_with($path, '/media/public/')
            ? substr($path, strlen('/media/public/'))
            : substr($path, strlen('/storage/'));
        Storage::disk('public')->delete($diskPath);
    }

    /** @return array<string, array<string, string>> */
    private function sections(): array
    {
        return [
            'Brand and search preview' => [
                'site_name' => 'Website name', 'public_font_family' => 'Public website font', 'public_font_size' => 'Public website text size', 'meta_description' => 'Search and link preview description',
                'favicon_url' => 'Favicon', 'logo_url' => 'Website logo',
                'nav_platform' => 'Platform navigation label', 'nav_packages' => 'Packages navigation label', 'nav_about' => 'About navigation label',
                'nav_demo' => 'Demo navigation label', 'nav_signin' => 'Sign in navigation label', 'nav_get_started' => 'Get started button label',
                'footer_explore' => 'Footer explore heading', 'footer_for_agents' => 'Footer agents heading', 'footer_subscription' => 'Footer subscription heading', 'footer_legal' => 'Footer legal heading',
                'footer_platform_link' => 'Footer platform link', 'footer_packages_link' => 'Footer packages link', 'footer_about_link' => 'Footer about link',
                'footer_signup_link' => 'Footer create workspace link', 'footer_signin_link' => 'Footer sign in link', 'footer_compare_link' => 'Footer compare link',
                'footer_terms_link' => 'Footer terms link', 'footer_privacy_link' => 'Footer privacy link',
            ],
            'Contact information & social media' => [
                'footer_phone' => 'Public contact phone', 'footer_whatsapp' => 'Public WhatsApp number',
                'footer_email' => 'Public contact email', 'footer_address' => 'Public office address',
                'footer_facebook_url' => 'Facebook page URL', 'footer_instagram_url' => 'Instagram profile URL',
                'footer_linkedin_url' => 'LinkedIn page URL', 'footer_tiktok_url' => 'TikTok profile URL',
            ],
            'Homepage hero and images' => [
                'hero_eyebrow' => 'Hero label', 'hero_title' => 'Main headline', 'hero_caption' => 'Main description', 'hero_image' => 'Main background image URL',
                'hero_slide2_title' => 'Slide 2 headline', 'hero_slide2_caption' => 'Slide 2 description', 'hero_slide2_image' => 'Slide 2 image URL',
                'hero_slide3_title' => 'Slide 3 headline', 'hero_slide3_caption' => 'Slide 3 description', 'hero_slide3_image' => 'Slide 3 image URL',
                'hero_checkout_note' => 'Payment note', 'module_strip_label' => 'Module strip label', 'module_pills' => 'Module labels (separate with |)',
            ],
            'Customer logos' => [
                'client_logos' => 'Approved client logos (one per line: Company name | Logo image URL | Optional website URL)',
            ],
            'Homepage introduction' => [
                'intro_eyebrow' => 'Section label', 'intro_title' => 'Section headline', 'intro_body' => 'Section description',
                'intro_bullet1' => 'Benefit 1', 'intro_bullet2' => 'Benefit 2', 'intro_bullet3' => 'Benefit 3',
            ],
            'Homepage capabilities' => [
                'features_eyebrow' => 'Section label', 'features_title' => 'Section headline', 'features_body' => 'Section description',
                'feature1_title' => 'Feature 1 title', 'feature1_body' => 'Feature 1 description', 'feature2_title' => 'Feature 2 title', 'feature2_body' => 'Feature 2 description',
                'feature3_title' => 'Feature 3 title', 'feature3_body' => 'Feature 3 description', 'feature4_title' => 'Feature 4 title', 'feature4_body' => 'Feature 4 description',
                'feature5_title' => 'Feature 5 title', 'feature5_body' => 'Feature 5 description', 'feature6_title' => 'Feature 6 title', 'feature6_body' => 'Feature 6 description',
                'feature7_title' => 'Feature 7 title', 'feature7_body' => 'Feature 7 description', 'feature8_title' => 'Feature 8 title', 'feature8_body' => 'Feature 8 description',
            ],
            'Data import callout' => [
                'import_eyebrow' => 'Section label', 'import_title' => 'Headline', 'import_body' => 'Description', 'import_button' => 'Button label',
            ],
            'Product preview, pricing and call to action' => [
                'walkthrough_eyebrow' => 'Preview label', 'walkthrough_title' => 'Preview headline', 'walkthrough_body' => 'Preview description',
                'walkthrough_video_url' => 'Optional product walkthrough video URL (MP4 or WebM)', 'walkthrough_poster_url' => 'Optional video poster image URL',
                'pricing_eyebrow' => 'Pricing label', 'pricing_title' => 'Pricing headline', 'pricing_body' => 'Pricing description', 'popular_package' => 'Popular package name',
                'pricing_page_title' => 'Packages page headline', 'pricing_page_body' => 'Packages page intro',
                'pricing_units_question' => 'Unit FAQ question', 'pricing_units_answer' => 'Unit FAQ answer',
                'pricing_payment_question' => 'Payment FAQ question', 'pricing_payment_answer' => 'Payment FAQ answer',
                'pricing_demo_question' => 'Demo FAQ question', 'pricing_demo_answer' => 'Demo FAQ answer',
                'cta_eyebrow' => 'Call to action label', 'cta_title' => 'Call to action headline', 'cta_body' => 'Call to action description', 'cta_button' => 'Call to action button',
                'website_qr_eyebrow' => 'Website QR label', 'website_qr_title' => 'Website QR headline',
            ],
            'Legal — Terms of Service' => [
                'terms_intro' => 'Introduction',
                'terms_account_title' => 'Section 1 heading', 'terms_account_body' => 'Section 1 content',
                'terms_subscription_title' => 'Section 2 heading', 'terms_subscription_body' => 'Section 2 content',
                'terms_records_title' => 'Section 3 heading', 'terms_records_body' => 'Section 3 content',
                'terms_personal_data_title' => 'Section 4 heading', 'terms_personal_data_body' => 'Section 4 content',
                'terms_acceptable_use_title' => 'Section 5 heading', 'terms_acceptable_use_body' => 'Section 5 content',
                'terms_integrations_title' => 'Section 6 heading', 'terms_integrations_body' => 'Section 6 content',
                'terms_service_title' => 'Section 7 heading', 'terms_service_body' => 'Section 7 content',
                'terms_ownership_title' => 'Section 8 heading', 'terms_ownership_body' => 'Section 8 content',
                'terms_suspension_title' => 'Section 9 heading', 'terms_suspension_body' => 'Section 9 content',
                'terms_liability_title' => 'Section 10 heading', 'terms_liability_body' => 'Section 10 content',
                'terms_law_title' => 'Section 11 heading', 'terms_law_body' => 'Section 11 content',
            ],
            'About page' => [
                'about_hero_eyebrow' => 'Hero label', 'about_hero_title' => 'Hero headline', 'about_hero_body' => 'Hero description',
                'about_intro_eyebrow' => 'Introduction label', 'about_intro_title' => 'Introduction headline', 'about_intro_body' => 'Introduction description', 'about_intro_note' => 'Introduction note',
                'about_steps_eyebrow' => 'Steps label', 'about_steps_title' => 'Steps headline',
                'about_step1_title' => 'Step 1 title', 'about_step1_body' => 'Step 1 description', 'about_step2_title' => 'Step 2 title', 'about_step2_body' => 'Step 2 description',
                'about_step3_title' => 'Step 3 title', 'about_step3_body' => 'Step 3 description', 'about_step4_title' => 'Step 4 title', 'about_step4_body' => 'Step 4 description',
            ],
            'Shared footer' => ['footer_description' => 'Footer description', 'footer_location' => 'Footer closing line'],
        ];
    }
}
