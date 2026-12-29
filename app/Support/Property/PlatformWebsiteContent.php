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
            'public_font_family' => 'dm_sans',
            'public_font_size' => 'large',
            'meta_description' => 'BomaLedger is property management software for Kenyan landlords and agencies. Manage units, tenants, leases, rent collection, M-Pesa payments and maintenance in one workspace.',
            'favicon_url' => '',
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
            'client_logos' => '',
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
            'pricing_page_body' => 'Compare BomaLedger property management plans for Kenyan landlords and property managers. Choose a unit allowance and billing term for your rental portfolio.',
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
            'about_step3_title' => 'Start your workspace', 'about_step3_body' => 'Explore your workspace for one hour, then choose a paid plan to continue.',
            'about_step4_title' => 'Manage your portfolio', 'about_step4_body' => 'Start using Property ERP and publish your agent website.',
            'footer_description' => 'One connected workspace for property teams. Manage the portfolio, serve tenants and make confident operating decisions.',
            'footer_location' => 'Built for property teams across Kenya.',
            'footer_phone' => '',
            'footer_whatsapp' => '',
            'footer_email' => '',
            'footer_address' => '',
            'footer_facebook_url' => '',
            'footer_instagram_url' => '',
            'footer_linkedin_url' => '',
            'footer_tiktok_url' => '',
            'terms_intro' => 'These terms explain the rules for accessing the platform, creating an agency workspace, and using the property operations tools. They apply to the account owner and every person invited into that workspace.',
            'terms_account_title' => '1. Accounts and workspace access',
            'terms_account_body' => 'The person who creates a workspace must provide accurate registration and billing details and must be authorized to act for the agency or business named in the account. Keep login credentials confidential, use individual accounts, and promptly remove access for people who leave your team. The workspace owner is responsible for activity carried out through its accounts and for assigning appropriate permissions.',
            'terms_subscription_title' => '2. Packages, capacity and payment',
            'terms_subscription_body' => 'Features, user access and unit capacity depend on the package shown at checkout or in the workspace subscription page. Package prices, billing periods, taxes and payment instructions are shown during purchase. Access may be limited when a package expires, a payment is reversed, or the workspace exceeds its paid capacity. Payment providers process transactions under their own terms; a payment is considered complete only after provider confirmation.',
            'terms_records_title' => '3. Workspace records and customer responsibilities',
            'terms_records_body' => 'The agency or property owner remains responsible for the accuracy, completeness and lawful use of property, landlord, tenant, employee, payment and accounting records entered into its workspace. Review imported data and generated reports before relying on them. Keep your own copies of records needed for statutory, contractual and business purposes. The platform does not replace signed leases, payment-provider statements, professional accounting advice, legal advice or required regulatory filings.',
            'terms_personal_data_title' => '4. Personal information',
            'terms_personal_data_body' => 'Only add personal information that you are authorized to use for the workspace purpose. Workspace owners must manage user access and handle requests concerning information they control. Our collection and use of information to provide the platform is described in the Privacy Policy. Do not use the platform to expose, sell or misuse another person’s information.',
            'terms_acceptable_use_title' => '5. Acceptable use and security',
            'terms_acceptable_use_body' => 'Do not use the platform to break the law, mislead users, interfere with service operation, probe or bypass security controls, upload malicious code, or access another workspace without authorization. Do not submit false payment evidence or use messaging tools for unlawful or unsolicited communications. Tell support promptly if you suspect account compromise or unauthorized access.',
            'terms_integrations_title' => '6. Integrations and third-party services',
            'terms_integrations_body' => 'Payment, messaging, email, identity, hosting and other integrations may be provided by third parties and may require separate setup, fees or terms. Their availability, delivery times and decisions are controlled by those providers. We do not represent that a provider will accept a transaction or deliver a message, and workspace users should reconcile important activity against provider records.',
            'terms_service_title' => '7. Availability and changes',
            'terms_service_body' => 'We may update, maintain or change platform features, package limits and technical requirements. We aim to keep the service available, but uninterrupted access cannot be guaranteed; maintenance, network failures, security events and provider outages may affect access. We will use reasonable efforts to communicate material service changes through the platform or the contact details on file.',
            'terms_ownership_title' => '8. Platform materials and feedback',
            'terms_ownership_body' => 'The platform software, design, documentation and brand materials belong to their respective owners and may be used only to access the service as permitted by these terms. You retain responsibility for the records you provide. If you send product suggestions, you allow us to use them to improve the service without compensation, provided this does not transfer ownership of your workspace records.',
            'terms_suspension_title' => '9. Suspension, cancellation and export',
            'terms_suspension_body' => 'You may stop using the service and manage renewal or cancellation through the subscription controls or support. We may restrict or suspend access where reasonably necessary to protect users, investigate suspected abuse, respond to non-payment, or comply with law; where practicable, we will notify the workspace owner. Before access ends, export and retain the records your business needs. Availability of records after expiry or account closure is subject to the applicable product process and legal requirements.',
            'terms_liability_title' => '10. Limits and responsibilities',
            'terms_liability_body' => 'The platform provides operational tools and recorded information; it is not a property, tenancy, tax, legal, investment or accounting adviser. You are responsible for reviewing records, reports and documents before relying on them or taking action. To the extent permitted by applicable law, we are not responsible for loss caused by inaccurate information entered by workspace users, decisions made from unreviewed outputs, or interruptions originating from third-party services. Nothing in these terms excludes a right or liability that applicable law does not allow to be excluded.',
            'terms_law_title' => '11. Governing law and questions',
            'terms_law_body' => 'These terms are governed by the laws of Kenya, subject to any mandatory rights or procedures that apply to a user. Contact us using the details below if you have a question or complaint. We will direct account, billing or technical requests to the appropriate support channel.',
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

        foreach (['favicon_url', 'logo_url', 'hero_image', 'hero_slide2_image', 'hero_slide3_image', 'walkthrough_poster_url'] as $key) {
            $content[$key] = self::resolvePublicUploadUrl($content[$key]);
        }
        if (trim($content['client_logos']) !== '') {
            $content['client_logos'] = implode("\n", array_map(static function (string $row): string {
                $parts = array_map('trim', explode('|', $row));
                if (isset($parts[1])) {
                    $parts[1] = self::resolvePublicUploadUrl($parts[1]);
                }

                return implode(' | ', $parts);
            }, preg_split('/\r\n|\r|\n/', $content['client_logos']) ?: []));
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

    /** @return list<array{name:string,logo:string,url:string}> */
    public static function clientLogos(): array
    {
        $rows = preg_split('/\\r\\n|\\r|\\n/', self::get('client_logos')) ?: [];
        $logos = [];
        foreach ($rows as $row) {
            $parts = array_map('trim', explode('|', $row));
            if (count($parts) < 2 || $parts[0] === '' || $parts[1] === '') {
                continue;
            }
            $logo = $parts[1];
            if (! str_starts_with($logo, '/') && ! filter_var($logo, FILTER_VALIDATE_URL)) {
                continue;
            }
            $url = $parts[2] ?? '';
            if ($url !== '' && ! filter_var($url, FILTER_VALIDATE_URL)) {
                $url = '';
            }
            $logos[] = ['name' => $parts[0], 'logo' => $logo, 'url' => $url];
        }

        return array_slice($logos, 0, 30);
    }

    /** @return array<string, string> */
    public static function publicFontOptions(): array
    {
        return [
            'dm_sans' => 'DM Sans',
            'manrope' => 'Manrope',
            'inter' => 'Inter',
            'open_sans' => 'Open Sans',
            'plus_jakarta_sans' => 'Plus Jakarta Sans',
            'roboto_condensed' => 'Roboto Condensed',
            'lato' => 'Lato',
            'system' => 'System default',
        ];
    }

    public static function publicFontFamily(?string $key = null): string
    {
        $key = $key ?? self::get('public_font_family');

        return self::publicFontOptions()[$key] ?? 'DM Sans';
    }

    public static function publicFontStylesheet(?string $key = null): ?string
    {
        $family = self::publicFontFamily($key);
        if ($family === 'System default') {
            return null;
        }

        $family = str_replace(' ', '+', $family);
        return 'https://fonts.googleapis.com/css2?family='.$family.':wght@400;500;600;700;800&display=swap';
    }

    /** @return array<string, string> */
    public static function publicFontSizeOptions(): array
    {
        return [
            'standard' => 'Standard (100%)',
            'large' => 'Large (110%)',
            'extra_large' => 'Extra large (120%)',
        ];
    }

    public static function publicFontSizeScale(?string $key = null): float
    {
        return match ($key ?? self::get('public_font_size')) {
            'standard' => 1.0,
            'extra_large' => 1.2,
            default => 1.1,
        };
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

    private static function resolvePublicUploadUrl(string $value): string
    {
        $path = (string) (parse_url(trim($value), PHP_URL_PATH) ?? '');
        $path = ltrim($path, '/');
        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }

        if (str_starts_with($path, 'website/') || str_starts_with($path, 'profile-photos/')) {
            return '/media/public/'.$path;
        }

        return $value;
    }
}
