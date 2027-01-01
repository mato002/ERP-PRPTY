<?php

use App\Http\Controllers\SuperAdmin\SuperAdminAgentWorkspaceController;
use App\Http\Controllers\SuperAdmin\SuperAdminConsoleController;
use App\Http\Controllers\SuperAdmin\SuperAdminCommunicationsController;
use App\Http\Controllers\SuperAdmin\SuperAdminSmsWalletController;
use App\Http\Controllers\SuperAdmin\SuperAdminIntegrationHealthController;
use App\Http\Controllers\SuperAdmin\SuperAdminOpsConsoleController;
use App\Http\Controllers\SuperAdmin\SuperAdminUserController;
use App\Http\Controllers\SuperAdmin\SuperAdminMobileNavigationController;
use App\Http\Controllers\SuperAdmin\SuperAdminWebsiteContentController;
use App\Http\Controllers\SuperAdmin\SuperAdminTestimonialController;
use Illuminate\Support\Facades\Route;

Route::middleware('superadmin')->prefix('superadmin')->name('superadmin.')->group(function () {
    Route::get('/', [SuperAdminConsoleController::class, 'dashboard'])->name('dashboard');
    Route::get('/financials', [SuperAdminConsoleController::class, 'financialOverview'])->name('financials');
    Route::post('/financials/expenses', [SuperAdminConsoleController::class, 'storePlatformExpense'])->name('financials.expenses.store');
    Route::get('/access-approvals', [SuperAdminConsoleController::class, 'accessApprovals'])->name('access_approvals');
    Route::patch('/access-approvals/{access}', [SuperAdminConsoleController::class, 'updateAccessApproval'])->name('access_approvals.update');
    Route::post('/access-approvals/bulk', [SuperAdminConsoleController::class, 'bulkAccessApprovals'])->name('access_approvals.bulk');
    Route::get('/roles-permissions', [SuperAdminConsoleController::class, 'rolesPermissions'])->name('roles_permissions');
    Route::put('/roles-permissions/{role}', [SuperAdminConsoleController::class, 'updateRolePermissions'])->name('roles_permissions.update');
    Route::get('/communications', [SuperAdminCommunicationsController::class, 'index'])->name('communications');
    Route::get('/demo-booking/google/connect', [\App\Http\Controllers\SuperAdmin\SuperAdminDemoBookingController::class, 'connect'])->name('demo_booking.google.connect');
    Route::post('/communications/{conversation}/reply', [SuperAdminCommunicationsController::class, 'reply'])->name('communications.reply');
    Route::get('/mobile-navigation', [SuperAdminMobileNavigationController::class, 'index'])->name('mobile_navigation');
    Route::post('/mobile-navigation', [SuperAdminMobileNavigationController::class, 'update'])->name('mobile_navigation.update');
    Route::get('/website-content', [SuperAdminWebsiteContentController::class, 'index'])->name('website_content');
    Route::put('/website-content', [SuperAdminWebsiteContentController::class, 'update'])->name('website_content.update');
    Route::get('/testimonials', [SuperAdminTestimonialController::class, 'index'])->name('testimonials');
    Route::patch('/testimonials/{testimonial}', [SuperAdminTestimonialController::class, 'update'])->name('testimonials.update');
    Route::delete('/testimonials/{testimonial}', [SuperAdminTestimonialController::class, 'destroy'])->name('testimonials.destroy');
    Route::get('/agent-workspaces', [SuperAdminAgentWorkspaceController::class, 'index'])->name('agent_workspaces');
    Route::post('/agent-workspaces/bulk', [SuperAdminAgentWorkspaceController::class, 'bulk'])->name('agent_workspaces.bulk');
    Route::get('/agent-branding', [SuperAdminAgentWorkspaceController::class, 'brandingIndex'])->name('agent_branding');
    Route::post('/my-property-palette', [SuperAdminAgentWorkspaceController::class, 'storeMyPropertyPalette'])->name('my_property_palette.store');
    Route::get('/agent-workspaces/{agent}/branding', [SuperAdminAgentWorkspaceController::class, 'branding'])->name('agent_workspaces.branding');
    Route::post('/agent-workspaces/{agent}/branding', [SuperAdminAgentWorkspaceController::class, 'storeBranding'])->name('agent_workspaces.branding.store');
    Route::get('/agent-workspaces/{agent}', [SuperAdminAgentWorkspaceController::class, 'show'])->name('agent_workspaces.show');
    Route::post('/agent-workspaces/{agent}/permissions', [SuperAdminAgentWorkspaceController::class, 'updatePermissions'])->name('agent_workspaces.permissions');
    Route::match(['get', 'post'], '/agent-workspaces/{agent}/impersonate', [SuperAdminAgentWorkspaceController::class, 'impersonate'])->name('agent_workspaces.impersonate');
    Route::post('/agent-workspaces/{agent}/transfer', [SuperAdminAgentWorkspaceController::class, 'transfer'])->name('agent_workspaces.transfer');
    Route::post('/agent-workspaces/{agent}/toggle-status', [SuperAdminAgentWorkspaceController::class, 'toggleStatus'])->name('agent_workspaces.toggle_status');
    Route::post('/agent-workspaces/{agent}/subscription', [SuperAdminAgentWorkspaceController::class, 'updateSubscription'])->name('agent_workspaces.subscription');
    Route::get('/sms-wallets', [SuperAdminSmsWalletController::class, 'index'])->name('sms_wallets');
    Route::get('/integration-health', [SuperAdminIntegrationHealthController::class, 'index'])->name('integration_health');
    Route::get('/webhook-logs', [SuperAdminIntegrationHealthController::class, 'index'])->name('webhook_logs');
    Route::get('/integrations', [SuperAdminIntegrationHealthController::class, 'index'])->name('integrations');
    Route::get('/audit-trail', [SuperAdminConsoleController::class, 'auditTrail'])->name('audit_trail');
    Route::post('/audit-trail/export-selected', [SuperAdminConsoleController::class, 'auditTrailExportSelected'])->name('audit_trail.export_selected');
    Route::get('/packages', [SuperAdminConsoleController::class, 'subscriptionPackages'])->name('console.packages');
    Route::get('/payment-gateways', [SuperAdminConsoleController::class, 'paymentGateways'])->name('console.payment_gateways');
    Route::post('/payment-gateways', [SuperAdminConsoleController::class, 'updatePaymentGateway'])->name('console.payment_gateways.update');
    Route::post('/packages', [SuperAdminConsoleController::class, 'storeSubscriptionPackage'])->name('console.packages.store');
    Route::patch('/packages/{package}', [SuperAdminConsoleController::class, 'updateSubscriptionPackage'])->name('console.packages.update');
    Route::delete('/packages/{package}', [SuperAdminConsoleController::class, 'deleteSubscriptionPackage'])->name('console.packages.delete');
    Route::post('/packages/bulk', [SuperAdminConsoleController::class, 'bulkSubscriptionPackages'])->name('console.packages.bulk');

    Route::get('/subscriptions', [SuperAdminConsoleController::class, 'agentSubscriptions'])->name('console.subscriptions');
    Route::post('/subscriptions/manual-payments', [SuperAdminConsoleController::class, 'recordManualSubscriptionPayment'])->name('console.subscriptions.manual_payment.store');
    Route::post('/subscriptions/complimentary', [SuperAdminConsoleController::class, 'grantComplimentarySubscription'])->name('console.subscriptions.complimentary.store');
    Route::patch('/subscriptions/{subscription}', [SuperAdminConsoleController::class, 'updateAgentSubscription'])->name('console.subscriptions.update');
    Route::post('/subscriptions/checkouts/{checkout}/verify', [SuperAdminConsoleController::class, 'verifySubscriptionCheckout'])->name('console.subscriptions.checkouts.verify');
    Route::post('/subscriptions/checkouts/{checkout}/retry', [SuperAdminConsoleController::class, 'retrySubscriptionCheckout'])->name('console.subscriptions.checkouts.retry');
    Route::post('/subscription-payments/{payment}/external-refund', [SuperAdminConsoleController::class, 'recordExternalSubscriptionRefund'])->name('console.subscription_payments.refund');
    Route::post('/subscriptions/bulk', [SuperAdminConsoleController::class, 'bulkAgentSubscriptions'])->name('console.subscriptions.bulk');
    Route::delete('/subscriptions/{subscription}', [SuperAdminConsoleController::class, 'deleteAgentSubscription'])->name('console.subscriptions.delete');

    Route::get('/users', [SuperAdminUserController::class, 'index'])->name('users.index');
    Route::post('/users/bulk', [SuperAdminUserController::class, 'bulk'])->name('users.bulk');
    Route::get('/users/create', [SuperAdminUserController::class, 'create'])->name('users.create');
    Route::post('/users', [SuperAdminUserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [SuperAdminUserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [SuperAdminUserController::class, 'update'])->name('users.update');

    Route::get('/ops', [SuperAdminOpsConsoleController::class, 'index'])->name('ops.index');
    Route::get('/maintenance', fn () => redirect()->route('superadmin.ops.index', ['tab' => 'maintenance']))->name('maintenance');
    Route::post('/ops/landlord-scope/assign', [SuperAdminOpsConsoleController::class, 'assignLandlord'])->name('ops.landlord_scope.assign');
    Route::post('/ops/landlord-scope/release', [SuperAdminOpsConsoleController::class, 'releaseLandlord'])->name('ops.landlord_scope.release');
    Route::post('/ops/properties/assign', [SuperAdminOpsConsoleController::class, 'assignProperty'])->name('ops.properties.assign');
});

Route::get('/google-calendar/demo-booking/callback', [\App\Http\Controllers\SuperAdmin\SuperAdminDemoBookingController::class, 'callback'])
    ->middleware('superadmin')
    ->name('superadmin.demo_booking.google.callback');
