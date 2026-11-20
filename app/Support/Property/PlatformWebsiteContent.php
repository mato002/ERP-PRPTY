<?php

namespace App\Support\Property;

use App\Models\PropertyPortalSetting;

final class PlatformWebsiteContent
{
    /** @return array<string, string> */
    public static function defaults(): array
    {
        return [
            'site_name' => 'Property ERP',
            'meta_description' => 'Property ERP connects portfolio, leasing, collections, maintenance and finance in one workspace.',
            'favicon_url' => '/favicon.svg',
            'logo_url' => '',
            'nav_platform' => 'Platform', 'nav_packages' => 'Packages', 'nav_about' => 'About us', 'nav_demo' => 'Book a demo', 'nav_signin' => 'Sign in', 'nav_get_started' => 'Get started',
            'footer_explore' => 'Explore', 'footer_for_agents' => 'For agents', 'footer_subscription' => 'Your subscription', 'footer_legal' => 'Legal',
            'footer_platform_link' => 'Platform', 'footer_packages_link' => 'Packages', 'footer_about_link' => 'About Property ERP',
            'footer_signup_link' => 'Create a workspace', 'footer_signin_link' => 'Sign in', 'footer_compare_link' => 'Compare unit limits',
            'footer_terms_link' => 'Terms & conditions', 'footer_privacy_link' => 'Privacy policy',
            'hero_eyebrow' => 'Property management, built for Kenya',
            'hero_title' => 'Know what’s paid. Know what needs attention.',
            'hero_caption' => 'Keep property records, leases, rent invoices, payment records and service requests together—so your team can spend less time chasing updates.',
            'hero_image' => 'https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=2200&q=88',
            'hero_slide2_title' => 'A clearer view of your portfolio.',
            'hero_slide2_caption' => 'Keep property and unit status, tenant records and rent activity organized in one workspace.',
            'hero_slide2_image' => 'https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=2200&q=88',
            'hero_slide3_title' => 'Built for the way property teams work.',
            'hero_slide3_caption' => 'Record rent payments, follow arrears and coordinate maintenance across your portfolio.',
            'hero_slide3_image' => 'https://images.unsplash.com/photo-1600607687920-4e2a09cf159d?auto=format&fit=crop&w=2200&q=88',
            'hero_checkout_note' => 'M-Pesa and card checkout for your subscription. In your workspace, match supported M-Pesa and bank payments to tenant accounts; channel setup depends on the provider.',
            'module_strip_label' => 'One workspace across',
            'module_pills' => 'Portfolio|Tenants & leasing|Collections|Maintenance|Accounting|Analytics',
            'intro_eyebrow' => 'Designed for real operations',
            'intro_title' => 'Stop matching rent records by hand.',
            'intro_body' => 'Bring property records, tenant activity, rent invoices, recorded payments and maintenance into one workspace that stays organized as your portfolio grows.',
            'intro_bullet1' => 'See property and unit status in one portfolio',
            'intro_bullet2' => 'Keep leases and tenant records together',
            'intro_bullet3' => 'Match supported M-Pesa and bank statement receipts to tenant accounts',
            'features_eyebrow' => 'Property operations',
            'features_title' => 'One workspace, with features that scale by plan.',
            'features_body' => 'Manage property operations with separate landlord trust balances, agency income, supported M-Pesa and bank statement matching, and landlord remittance statements. Availability depends on package and provider setup.',
            'feature1_title' => 'Portfolio & trust accounting', 'feature1_body' => 'Organize properties and keep landlord balances, agency fees, deposits and operating accounts distinct in the accounting ledger.',
            'feature2_title' => 'Leasing & tenants', 'feature2_body' => 'Manage tenant records, applications, leases and notices.',
            'feature3_title' => 'M-Pesa & bank reconciliation', 'feature3_body' => 'Receive supported Daraja M-Pesa transactions and import Safaricom, Equity and Co-op statements to match tenant receipts and review unmatched items.',
            'feature4_title' => 'Maintenance & water billing', 'feature4_body' => 'Coordinate requests and jobs, record water meter readings, calculate charges, and add them to tenant invoices.',
            'feature5_title' => 'Landlord remittance statements', 'feature5_body' => 'Generate printable and PDF statements with collected rent, management fees, expenses and net amounts due, then track remittance payouts.',
            'feature6_title' => 'Teams & data imports', 'feature6_body' => 'Coordinate staff, roles, attendance and leave, and import supported property, tenant, payment and finance registers from CSV or compatible exports. Import scope depends on your file format.',
            'feature7_title' => 'Listings & websites', 'feature7_body' => 'Publish available units on your branded agent website.',
            'feature8_title' => 'Reports & analytics', 'feature8_body' => 'Turn daily activity into useful portfolio insight.',
            'walkthrough_eyebrow' => 'A look inside',
            'walkthrough_title' => 'See how a normal workday connects.',
            'walkthrough_body' => 'Explore a sample portfolio, tenancy, collections or maintenance screen. The records shown are fictional examples of the product workflow.',
            'walkthrough_video_url' => '',
            'walkthrough_poster_url' => '',
            'import_eyebrow' => 'Switching from spreadsheets?',
            'import_title' => 'Bring supported records into your workspace.',
            'import_body' => 'Use CSV and compatible register imports for supported property, tenant and finance data. Book a demo to confirm your file format and import scope.',
            'import_button' => 'Discuss your data import',
            'pricing_eyebrow' => 'Straightforward packages',
            'pricing_title' => 'Choose your portfolio size.',
            'pricing_body' => 'Choose a unit allowance and compare the tools included in each package. Payment channels depend on workspace and provider setup.',
            'pricing_page_title' => 'Plans that grow with your portfolio',
            'pricing_page_body' => 'Choose a unit allowance that fits today. Vacant and occupied rentable units both count.',
            'pricing_units_question' => 'What counts as a unit?', 'pricing_units_answer' => 'Each rentable unit counts, whether vacant or occupied.',
            'pricing_payment_question' => 'What happens after payment?', 'pricing_payment_answer' => 'Checkout is confirmed by the payment provider; access activates after confirmation.',
            'pricing_demo_question' => 'Can I see the workflow first?', 'pricing_demo_answer' => 'Yes. Book a product demo to talk through your workflow.',
            'popular_package' => 'Business',
            'cta_eyebrow' => 'Get started',
            'cta_title' => 'Give your property team one clear place to work.',
            'cta_body' => 'Choose a package, create your workspace and complete checkout online.',
            'cta_button' => 'Start your subscription',
            'website_qr_eyebrow' => 'Share Property ERP', 'website_qr_title' => 'Take our website to your next poster.',
            'about_hero_eyebrow' => 'About Property ERP',
            'about_hero_title' => 'Property work, brought together.',
            'about_hero_body' => 'One workspace for property teams to manage portfolios, serve tenants and make confident decisions.',
            'about_intro_eyebrow' => 'One system for the whole operation',
            'about_intro_title' => 'From your first units to a growing portfolio.',
            'about_intro_body' => 'Property ERP connects records for properties, leasing, collections, maintenance, finance and reporting in one workspace.',
            'about_intro_note' => 'Choose a package by unit capacity. Feature availability varies by package; Super Admin remains a separate platform operations panel.',
            'about_steps_eyebrow' => 'How it works',
            'about_steps_title' => 'From package to property workspace.',
            'about_step1_title' => 'Choose your capacity', 'about_step1_body' => 'Compare plans by unit count and billing term.',
            'about_step2_title' => 'Create your account', 'about_step2_body' => 'Register your agency and set up its workspace.',
            'about_step3_title' => 'Complete checkout', 'about_step3_body' => 'Pay securely; access activates after payment confirmation.',
            'about_step4_title' => 'Manage your portfolio', 'about_step4_body' => 'Start using Property ERP and publish your agent website.',
            'footer_description' => 'One connected workspace for property teams. Manage the portfolio, serve tenants and make confident operating decisions.',
            'footer_location' => 'Built for property teams across Kenya.',
        ];
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        $defaults = self::defaults();
        $raw = PropertyPortalSetting::getGlobalValue('platform_website_content');
        $saved = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($saved)) {
            return $defaults;
        }

        $content = array_replace($defaults, array_intersect_key($saved, $defaults));
        if (trim($content['site_name']) === '') {
            $content['site_name'] = $defaults['site_name'];
        }
        // Older saved website copy may still contain the original product name.
        // Keep that copy in sync with the configurable public brand name.
        $brandName = trim($content['site_name']) !== '' ? trim($content['site_name']) : $defaults['site_name'];
        foreach ($content as $key => $value) {
            if ($key !== 'site_name' && is_string($value)) {
                $content[$key] = str_replace('Property ERP', $brandName, $value);
            }
        }
        $copyRefreshes = [
            'hero_checkout_note' => [
                'M-Pesa and card checkout for your subscription. Rent payment recording and tracking inside the workspace.',
                $defaults['hero_checkout_note'],
            ],
            'features_body' => [
                'Every package includes property and tenant records, rent invoicing, payment recording and core reports. Higher packages unlock additional tools. Compare the included features below; SMS and bulk email usage are charged separately.',
                $defaults['features_body'],
            ],
            'feature3_title' => ['Collections', $defaults['feature3_title']],
            'feature3_body' => ['Track rent, invoices, payments, arrears and reminders.', $defaults['feature3_body']],
            'feature6_title' => ['Team & HR', $defaults['feature6_title']],
            'feature6_body' => ['Coordinate staff, roles, attendance and leave workflows.', $defaults['feature6_body']],
            'feature1_title' => ['Portfolio management', $defaults['feature1_title']],
            'feature1_body' => ['Organize properties, units, landlords and occupancy.', $defaults['feature1_body']],
            'feature4_title' => ['Maintenance', $defaults['feature4_title']],
            'feature4_body' => ['Coordinate requests, jobs, vendors and work progress.', $defaults['feature4_body']],
            'feature5_title' => ['Accounting', $defaults['feature5_title']],
            'feature5_body' => ['Connect property income, bills, expenses and reconciliation.', $defaults['feature5_body']],
            'pricing_body' => [
                'Every tier has a clear unit allowance and feature list. Business is a popular fit for growing teams that need staff access and reconciliation.',
                $defaults['pricing_body'],
            ],
        ];

        foreach ($copyRefreshes as $key => [$oldCopy, $newCopy]) {
            if (($saved[$key] ?? null) === $oldCopy) {
                $content[$key] = $newCopy;
            }
        }

        return $content;
    }

    public static function get(string $key): string
    {
        return self::all()[$key] ?? '';
    }

    public static function brandNameForCurrentSite(): string
    {
        return PropertyWorkspaceBranding::publicSiteSnapshot(self::get('site_name'))['company_name'];
    }

    /** @param array<string, string> $content */
    public static function save(array $content): void
    {
        PropertyPortalSetting::setGlobalValue('platform_website_content', json_encode($content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
