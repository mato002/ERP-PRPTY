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

    private const SUPERADMIN_PALETTE_SETTING = 'superadmin_property_brand_palette';

    /** @var list<string> */
    public const OPTIONS = [
        self::PLATFORM,
        self::PASSION_HOMES,
        self::SLATE_ROYAL_BLUE,
        self::CHARCOAL_INDIGO,
        self::CLEAN_LIGHT_MONOCHROME,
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
     *     canvas: string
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
