<?php

namespace App\Support\Property;

use App\Models\User;
use App\Models\PropertyPortalSetting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;

final class PropertyBrandPalette
{
    public const PLATFORM = 'platform';

    public const PASSION_HOMES = 'passion-homes';

    public const SLATE_ROYAL_BLUE = 'slate-royal-blue';

    public const CHARCOAL_INDIGO = 'charcoal-indigo';

    public const CLEAN_LIGHT_MONOCHROME = 'clean-light-monochrome';

    public const EXECUTIVE_NAVY_GOLD = 'executive-navy-gold';

    public const CLINICAL_AZURE_MINT = 'clinical-azure-mint';

    public const FOREST_EARTH = 'forest-earth';

    public const CYBER_VIOLET_NEON = 'cyber-violet-neon';

    public const INDUSTRIAL_STEEL_AMBER = 'industrial-steel-amber';

    public const VELVET_ROSE_CHAMPAGNE = 'velvet-rose-champagne';

    public const CPANEL_BLUE_SLATE = 'cpanel-blue-slate';

    public const REAL_ESTATE_DASHBOARD = 'real-estate-dashboard';

    private const SUPERADMIN_PALETTE_SETTING = 'superadmin_property_brand_palette';

    /** @var list<string> */
    public const OPTIONS = [
        self::PLATFORM,
        self::PASSION_HOMES,
        self::SLATE_ROYAL_BLUE,
        self::CHARCOAL_INDIGO,
        self::CLEAN_LIGHT_MONOCHROME,
        self::EXECUTIVE_NAVY_GOLD,
        self::CLINICAL_AZURE_MINT,
        self::FOREST_EARTH,
        self::CYBER_VIOLET_NEON,
        self::INDUSTRIAL_STEEL_AMBER,
        self::VELVET_ROSE_CHAMPAGNE,
        self::CPANEL_BLUE_SLATE,
        self::REAL_ESTATE_DASHBOARD,
    ];

    /**
     * Named palettes. Switch `brand_palette` in branding settings and public + portal chrome follow.
     *
     * @return array<string, array{
     *     label: string,
     *     hint: string,
     *     primary: string,
     *     primary_hover: string,
     *     primary_dark: string,
     *     primary_soft: string,
     *     cta: string,
     *     cta_hover: string,
     *     gold: string,
     *     navy: string,
     *     navy_hover: string,
     *     navy_border: string,
     *     highlight: string,
     *     on_primary: string,
     *     canvas: string,
     *     chart_colors?: list<string>
     * }>
     */
    public static function all(): array
    {
        return [
            self::PLATFORM => [
                'label' => 'Platform teal',
                'hint' => 'Current system green used across the product.',
                'primary' => '#059669',
                'primary_hover' => '#047857',
                'primary_dark' => '#065f46',
                'primary_soft' => '#ecfdf5',
                'cta' => '#059669',
                'cta_hover' => '#047857',
                'gold' => '#f59e0b',
                'navy' => '#2f4f4f',
                'navy_hover' => '#406866',
                'navy_border' => '#264040',
                'highlight' => '#6ee7b7',
                'on_primary' => '#ffffff',
                'canvas' => '#e8ecf1',
            ],
            self::PASSION_HOMES => [
                'label' => 'Passion Homes',
                'hint' => 'Business-card brick red and cerulean on a quiet slate shell. Red is for actions and the active mark. Blue is for links and secondary labels.',
                'primary' => '#C0392B',
                'primary_hover' => '#922B21',
                'primary_dark' => '#7B1E16',
                'primary_soft' => '#FDEDEC',
                'cta' => '#C0392B',
                'cta_hover' => '#8B0000',
                'gold' => '#1B75BC',
                'navy' => '#0F172A',
                'navy_hover' => '#1E293B',
                'navy_border' => '#1E293B',
                'highlight' => '#F5B7B1',
                'on_primary' => '#ffffff',
                'canvas' => '#F8FAFC',
            ],
            self::SLATE_ROYAL_BLUE => [
                'label' => 'Slate & Royal Blue',
                'hint' => 'Enterprise slate and royal blue with a dark navy sidebar, white header, and soft gray workspace.',
                'primary' => '#2563EB',
                'primary_hover' => '#1D4ED8',
                'primary_dark' => '#1E40AF',
                'primary_soft' => '#EFF6FF',
                'cta' => '#2563EB',
                'cta_hover' => '#1D4ED8',
                'gold' => '#3B82F6',
                'navy' => '#0F172A',
                'navy_hover' => '#1E293B',
                'navy_border' => '#1E293B',
                'highlight' => '#93C5FD',
                'on_primary' => '#ffffff',
                'canvas' => '#F8FAFC',
            ],
            self::CHARCOAL_INDIGO => [
                'label' => 'Charcoal & Indigo',
                'hint' => 'A modern charcoal shell with indigo actions and light lavender highlights.',
                'primary' => '#4F46E5',
                'primary_hover' => '#4338CA',
                'primary_dark' => '#3730A3',
                'primary_soft' => '#EEF2FF',
                'cta' => '#4F46E5',
                'cta_hover' => '#4338CA',
                'gold' => '#6366F1',
                'navy' => '#111827',
                'navy_hover' => '#1F2937',
                'navy_border' => '#1F2937',
                'highlight' => '#A5B4FC',
                'on_primary' => '#ffffff',
                'canvas' => '#F9FAFB',
            ],
            self::CLEAN_LIGHT_MONOCHROME => [
                'label' => 'Clean Light Monochrome',
                'hint' => 'A bright white shell with subtle gray borders, slate actions, and a neutral canvas.',
                'primary' => '#0F172A',
                'primary_hover' => '#18181B',
                'primary_dark' => '#0F172A',
                'primary_soft' => '#F1F5F9',
                'cta' => '#0F172A',
                'cta_hover' => '#18181B',
                'gold' => '#334155',
                'navy' => '#FFFFFF',
                'navy_hover' => '#F1F5F9',
                'navy_border' => '#E5E7EB',
                'highlight' => '#64748B',
                'on_primary' => '#ffffff',
                'canvas' => '#FAFAFA',
            ],
            self::EXECUTIVE_NAVY_GOLD => [
                'label' => 'Executive Navy & Gold',
                'hint' => 'Deep navy, slate, and a restrained gold accent for finance, legal, and corporate teams.',
                'primary' => '#17365D',
                'primary_hover' => '#102844',
                'primary_dark' => '#0B1F38',
                'primary_soft' => '#F4F1E8',
                'cta' => '#8A651A',
                'cta_hover' => '#705114',
                'gold' => '#B58A36',
                'navy' => '#101C2C',
                'navy_hover' => '#1B2B40',
                'navy_border' => '#2C3C52',
                'highlight' => '#D7BC78',
                'on_primary' => '#ffffff',
                'canvas' => '#F5F6F8',
            ],
            self::CLINICAL_AZURE_MINT => [
                'label' => 'Clinical Azure & Mint',
                'hint' => 'Clear medical blue with soft mint and calm gray-white surfaces for healthcare and wellness.',
                'primary' => '#1677B8',
                'primary_hover' => '#115F94',
                'primary_dark' => '#0E4A73',
                'primary_soft' => '#EAF7F4',
                'cta' => '#147A63',
                'cta_hover' => '#105F4D',
                'gold' => '#58B9A4',
                'navy' => '#17364A',
                'navy_hover' => '#214B61',
                'navy_border' => '#315A6E',
                'highlight' => '#9DE1D0',
                'on_primary' => '#ffffff',
                'canvas' => '#F4F8FA',
            ],
            self::FOREST_EARTH => [
                'label' => 'Forest & Earth',
                'hint' => 'Forest green, olive, and warm sand for agriculture, land, and nature-focused property teams.',
                'primary' => '#286044',
                'primary_hover' => '#1F4B35',
                'primary_dark' => '#173B2A',
                'primary_soft' => '#F2F0E5',
                'cta' => '#596B37',
                'cta_hover' => '#46552B',
                'gold' => '#A8895E',
                'navy' => '#24352B',
                'navy_hover' => '#34483A',
                'navy_border' => '#405447',
                'highlight' => '#B8C58A',
                'on_primary' => '#ffffff',
                'canvas' => '#F4F1E8',
            ],
            self::CYBER_VIOLET_NEON => [
                'label' => 'Cyber Violet & Neon',
                'hint' => 'Electric violet and cyan on a deep slate shell for technology, SaaS, and modern teams.',
                'primary' => '#7C3AED',
                'primary_hover' => '#6D28D9',
                'primary_dark' => '#4C1D95',
                'primary_soft' => '#F3EFFF',
                'cta' => '#7C3AED',
                'cta_hover' => '#6D28D9',
                'gold' => '#22D3EE',
                'navy' => '#11121B',
                'navy_hover' => '#1D2030',
                'navy_border' => '#303448',
                'highlight' => '#67E8F9',
                'on_primary' => '#ffffff',
                'canvas' => '#F7F6FB',
            ],
            self::INDUSTRIAL_STEEL_AMBER => [
                'label' => 'Industrial Steel & Amber',
                'hint' => 'Charcoal steel, clear amber actions, and high-contrast surfaces for logistics and manufacturing.',
                'primary' => '#3F4A56',
                'primary_hover' => '#303943',
                'primary_dark' => '#252D35',
                'primary_soft' => '#FFF4DF',
                'cta' => '#D97706',
                'cta_hover' => '#B45309',
                'gold' => '#D97706',
                'navy' => '#252B31',
                'navy_hover' => '#343C44',
                'navy_border' => '#444E58',
                'highlight' => '#FBBF24',
                'on_primary' => '#ffffff',
                'canvas' => '#F1F3F5',
            ],
            self::VELVET_ROSE_CHAMPAGNE => [
                'label' => 'Velvet Rose & Champagne',
                'hint' => 'Deep burgundy and champagne on soft cream for hospitality, luxury living, and boutique portfolios.',
                'primary' => '#7A2946',
                'primary_hover' => '#642039',
                'primary_dark' => '#4D182B',
                'primary_soft' => '#F8EEF1',
                'cta' => '#80602F',
                'cta_hover' => '#684D26',
                'gold' => '#B08D57',
                'navy' => '#34242D',
                'navy_hover' => '#49333E',
                'navy_border' => '#5A414D',
                'highlight' => '#D9C29A',
                'on_primary' => '#ffffff',
                'canvas' => '#FBF7F0',
            ],
            self::CPANEL_BLUE_SLATE => [
                'label' => 'cPanel Blue & Slate',
                'hint' => 'Dark blue-gray shell, crisp white workspace, familiar cPanel blue controls, and a restrained orange accent.',
                'primary' => '#1769AA',
                'primary_hover' => '#12588F',
                'primary_dark' => '#263B4E',
                'primary_soft' => '#EAF3FA',
                'cta' => '#1769AA',
                'cta_hover' => '#12588F',
                'gold' => '#E87924',
                'navy' => '#202A50',
                'navy_hover' => '#29365F',
                'navy_border' => '#35416A',
                'highlight' => '#63A5D7',
                'on_primary' => '#ffffff',
                'canvas' => '#F3F5F7',
            ],
            self::REAL_ESTATE_DASHBOARD => [
                'label' => 'Real Estate Dashboard',
                'hint' => 'White workspace, navy text, bright blue actions, and a clear blue, red, teal, yellow, and orange chart palette.',
                'primary' => '#2697F3',
                'primary_hover' => '#167FD4',
                'primary_dark' => '#0B2148',
                'primary_soft' => '#EAF4FF',
                'cta' => '#2697F3',
                'cta_hover' => '#167FD4',
                'gold' => '#FFC83D',
                'navy' => '#FFFFFF',
                'navy_hover' => '#F3F6FA',
                'navy_border' => '#DFE4EC',
                'highlight' => '#EF4B55',
                'on_primary' => '#FFFFFF',
                'canvas' => '#F7F8FA',
                'chart_colors' => ['#2697F3', '#EF4B55', '#20B4B2', '#FFCC45', '#FF8A00'],
            ],
        ];
    }

    public static function normalize(?string $key): string
    {
        $key = strtolower(trim((string) $key));

        return in_array($key, self::OPTIONS, true) ? $key : self::PLATFORM;
    }

    /**
     * @return array<string, string>
     */
    public static function tokens(?string $key = null): array
    {
        $palettes = self::all();
        $normalized = self::normalize($key);

        return $palettes[$normalized];
    }

    public static function color(?string $key, string $token = 'primary'): string
    {
        $tokens = self::tokens($key);

        return (string) ($tokens[$token] ?? $tokens['primary']);
    }

    public static function resolve(string $surface = 'portal'): string
    {
        $surface = strtolower(trim($surface));

        if ($surface === 'portal') {
            $user = Auth::user();
            if ($user instanceof User && ($user->is_super_admin ?? false) === true
                && Schema::hasTable('property_portal_settings')
                && Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
                $personalPalette = PropertyPortalSetting::query()
                    ->where('agent_user_id', (int) $user->id)
                    ->where('key', self::SUPERADMIN_PALETTE_SETTING)
                    ->value('value');

                if (is_string($personalPalette) && $personalPalette !== '') {
                    return self::normalize($personalPalette);
                }
            }
        }

        $raw = match ($surface) {
            'public' => PropertyWorkspaceBranding::forPublicSite('brand_palette', self::PLATFORM),
            'guest' => PropertyWorkspaceBranding::forGuestPage('brand_palette', self::PLATFORM),
            default => PropertyWorkspaceBranding::get('brand_palette', self::PLATFORM),
        };

        return self::normalize($raw);
    }

    public static function persistForSuperAdmin(User $user, ?string $key): string
    {
        if (($user->is_super_admin ?? false) !== true) {
            abort(403);
        }
        if (! Schema::hasTable('property_portal_settings') || ! Schema::hasColumn('property_portal_settings', 'agent_user_id')) {
            throw new \RuntimeException('User-scoped property branding settings are unavailable.');
        }

        $normalized = self::normalize($key);
        PropertyPortalSetting::query()->updateOrCreate(
            ['agent_user_id' => (int) $user->id, 'key' => self::SUPERADMIN_PALETTE_SETTING],
            ['value' => $normalized]
        );

        return $normalized;
    }

    public static function cssDeclarations(?string $key = null): string
    {
        $t = self::tokens($key);

        return implode('; ', [
            '--brand-primary: '.$t['primary'],
            '--brand-primary-hover: '.$t['primary_hover'],
            '--brand-primary-dark: '.$t['primary_dark'],
            '--brand-primary-soft: '.$t['primary_soft'],
            '--brand-cta: '.$t['cta'],
            '--brand-cta-hover: '.$t['cta_hover'],
            '--brand-gold: '.$t['gold'],
            '--brand-navy: '.$t['navy'],
            '--brand-navy-hover: '.$t['navy_hover'],
            '--brand-navy-border: '.$t['navy_border'],
            '--brand-highlight: '.$t['highlight'],
            '--brand-on-primary: '.$t['on_primary'],
            '--brand-canvas: '.($t['canvas'] ?? '#e8ecf1'),
            '--brand-accent: '.$t['gold'],
            ...(array_key_exists('chart_colors', $t) ? [
                '--brand-chart-blue: '.$t['chart_colors'][0],
                '--brand-chart-red: '.$t['chart_colors'][1],
                '--brand-chart-teal: '.$t['chart_colors'][2],
                '--brand-chart-yellow: '.$t['chart_colors'][3],
                '--brand-chart-orange: '.$t['chart_colors'][4],
            ] : []),
        ]);
    }

    public static function htmlRootAttributes(string $surface = 'portal'): HtmlString
    {
        $key = self::resolve($surface);

        return new HtmlString(
            'data-brand-palette="'.e($key).'" style="'.self::cssDeclarations($key).'"'
        );
    }

    public static function persist(?string $key, ?int $agentUserId = null, ?User $user = null): string
    {
        $normalized = self::normalize($key);

        if ($agentUserId !== null && $agentUserId > 0) {
            PropertyWorkspaceBranding::set('brand_palette', $normalized, $agentUserId);
            self::syncDocumentColour($normalized, $agentUserId);
        } else {
            PropertyWorkspaceBranding::setForSettings('brand_palette', $normalized, $user ?? Auth::user());
            self::syncDocumentColour($normalized, PropertyWorkspaceBranding::settingsEditorAgentUserId($user));
        }

        return $normalized;
    }

    private static function syncDocumentColour(string $paletteKey, ?int $agentUserId): void
    {
        $colour = self::color($paletteKey, 'primary');
        $raw = $agentUserId
            ? (string) (PropertyWorkspaceBranding::getForAgent('branding', $agentUserId, '') ?? '')
            : (string) (PropertyWorkspaceBranding::getForSettings('branding', '') ?? '');

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            $decoded = [];
        }
        $decoded['colour'] = $colour;
        $json = json_encode($decoded, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{"colour":"'.$colour.'"}';

        if ($agentUserId) {
            PropertyWorkspaceBranding::set('branding', $json, $agentUserId);

            return;
        }

        PropertyWorkspaceBranding::setForSettings('branding', $json);
    }
}
