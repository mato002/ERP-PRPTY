<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\PlatformTestimonial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

final class SuperAdminTestimonialController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', 'pending');
        abort_unless(in_array($status, ['pending', 'approved', 'rejected', 'all'], true), 404);

        $testimonials = PlatformTestimonial::query()
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")
            ->orderBy('sort_order')->orderByDesc('created_at')
            ->paginate(20)->withQueryString();

        return view('superadmin.console.testimonials', compact('testimonials', 'status'));
    }

    public function update(Request $request, PlatformTestimonial $testimonial): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role' => ['nullable', 'string', 'max:160'],
            'company' => ['nullable', 'string', 'max:160'],
            'portfolio_units' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'quote' => ['required', 'string', 'min:15', 'max:1500'],
            'status' => ['required', 'in:pending,approved,rejected'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=1600,max_height=600'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        if ($data['status'] === 'approved' && ! $testimonial->consent_to_publish) {
            return back()->withErrors(['status' => 'This customer did not grant publication permission, so the feedback cannot be approved.']);
        }

        $oldLogoPath = $testimonial->logo_path;
        $newLogoPath = $request->file('logo')?->store('property/branding/testimonials', 'public');
        unset($data['logo'], $data['remove_logo']);

        if ($newLogoPath) {
            $data['logo_path'] = $newLogoPath;
        } elseif ($request->boolean('remove_logo')) {
            $data['logo_path'] = null;
        }

        $testimonial->update($data);

        if ($oldLogoPath && $oldLogoPath !== $testimonial->logo_path) {
            Storage::disk('public')->delete($oldLogoPath);
        }

        return back()->with('success', 'Feedback updated. Approved feedback is now visible on the public homepage.');
    }

    public function destroy(PlatformTestimonial $testimonial): RedirectResponse
    {
        if ($testimonial->logo_path) {
            Storage::disk('public')->delete($testimonial->logo_path);
        }

        $testimonial->delete();

        return back()->with('success', 'Feedback deleted.');
    }
}
