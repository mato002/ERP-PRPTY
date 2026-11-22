<?php

namespace App\Services\Property;

/** Curated how-to guidance for the property workspace advisor. */
final class PropertyAdvisorKnowledgeBase
{
    /** @var list<array{keywords: list<string>, answer: string}> */
    private const FAQS = [
        ['keywords' => ['property charges', 'charge rates', 'property charge', 'service charge', 'rates on property'], 'answer' => 'Set recurring or one-off property charge rates from Portfolio → Properties: open the property, choose Edit, then configure its charge templates/rates. To review or post billed charge lines, use Collections → Utilities/Charges.'],
        ['keywords' => ['record credits', 'record tenant credit', 'tenant credit', 'advance credit', 'credit balance'], 'answer' => 'Record and review tenant advance credits in Collections → Tenant credits. For a payment received from a tenant, record it in Payments/Collections → Payments and allocate it to an invoice; unmatched bank or M-Pesa credits can be assigned under Payments → Unmatched.'],
        ['keywords' => ['unmatched payment', 'allocate payment', 'assign payment', 'mpesa unmatched'], 'answer' => 'Open Payments → Unmatched (or Revenue → Equity → Unmatched in the classic navigation), select the payment, and assign it to the correct tenant/invoice. To record a new receipt, use Payments → Record payment.'],
        ['keywords' => ['navigation', 'sidebar', 'side bar', 'menu layout', 'change menu', 'change sidebar'], 'answer' => 'Change the navigation layout in Settings → System setup → Application. There you can choose the navigation mode (classic, workspace, or hybrid) and place navigation in the sidebar, header, or both. Access is limited to users with settings management permission.'],
        ['keywords' => ['customize sidebar', 'reorder navigation', 'navigation order', 'edit sidebar links'], 'answer' => 'The application settings let an authorized administrator choose the navigation mode and placement. The available navigation entries are defined by the product and a user’s permissions; Settings → System setup → Application does not provide arbitrary link editing or drag-and-drop ordering.'],
        ['keywords' => ['add property', 'register property', 'new property', 'building'], 'answer' => 'Go to Portfolio → Properties and choose Add property. Add its units, ownership/landlord details, and any charge templates from the property workspace.'],
        ['keywords' => ['add unit', 'create unit', 'unit details', 'spaces'], 'answer' => 'Open Portfolio → Units (or a property → Units) to create and manage units. Occupancy and unit status are available under Portfolio → Occupancy.'],
        ['keywords' => ['landlord', 'owner', 'ownership share'], 'answer' => 'Manage landlord records and property ownership under Portfolio → Landlords. Open a property to attach landlords and update ownership shares.'],
        ['keywords' => ['tenant', 'tenant profile', 'resident directory'], 'answer' => 'Find and manage residents under Tenants & Leases → Directory. Open a tenant profile for contact details, ledger, documents, and related lease/payment actions.'],
        ['keywords' => ['lease', 'create lease', 'renew lease', 'lease expiry'], 'answer' => 'Manage leases under Tenants & Leases → Leases. Use the Expiring soon view to find leases that need renewal or follow-up; lease creation is available from the tenant or lease workspace.'],
        ['keywords' => ['rent invoice', 'generate invoice', 'billing schedule', 'invoice billing'], 'answer' => 'Use Collections → Invoices & billing to review invoices and billing schedules, issue rent invoices, and inspect invoice status. Lease rent and billing terms are maintained in the lease.'],
        ['keywords' => ['arrears', 'overdue rent', 'tenant owes', 'outstanding balance'], 'answer' => 'Open Collections → Arrears to review overdue tenant balances and follow up. Reports → Landlord → Rent collection provides date-filtered collection reporting and exports.'],
        ['keywords' => ['receipt', 'record payment', 'tenant paid', 'payment received'], 'answer' => 'Record a tenant receipt from Payments → Record payment. Then review allocation against invoices in Payments/Collections → Payments.'],
        ['keywords' => ['deposit', 'security deposit', 'deposit refund'], 'answer' => 'Configure deposit types and rules in Settings → Fees & rules → Deposit rules. Tenant deposit balances and transactions are available from the tenant and collections workspaces.'],
        ['keywords' => ['maintenance request', 'repair', 'work order'], 'answer' => 'Create and track repair jobs in Maintenance → Requests. Assign a vendor and update status there; supplier records, requests for quotation, quotes, work records, and bills are in Suppliers.'],
        ['keywords' => ['vendor', 'supplier', 'contractor'], 'answer' => 'Manage suppliers in Suppliers → Directory. The Suppliers workspace also contains the vendor hub, RFQ & bidding, quotes, work records, performance, and vendor bills.'],
        ['keywords' => ['vacant unit', 'vacancy', 'listing', 'publish listing'], 'answer' => 'Find available units under Listings → Vacant units. Add photos and listing details there, then manage published ads, leads, and rental applications in the Listings workspace.'],
        ['keywords' => ['tenant application', 'rental application', 'applicant'], 'answer' => 'Review prospective tenants in Listings → Applications. New enquiries and follow-up are under Listings → Leads.'],
        ['keywords' => ['utility charge', 'water bill', 'electricity bill', 'meter reading'], 'answer' => 'Use Collections → Utilities to enter or review utility readings and charge periods, then review generated charge lines in Utilities/Charges. Configure property-specific charge rates on Portfolio → Properties → Edit.'],
        ['keywords' => ['expense', 'record expense', 'property expense'], 'answer' => 'Record and review operating costs in Accounting → Expenses. Configure reusable expense definitions and expense rules under Settings → Fees & rules.'],
        ['keywords' => ['accounting entry', 'journal', 'chart of accounts'], 'answer' => 'Use Accounting → Entries for accounting transactions, Accounting → Reports for trial balance and financial statements, and Settings → Accounting setup for account mappings.'],
        ['keywords' => ['payroll', 'staff salary'], 'answer' => 'Staff and payroll tools are under HR → Payroll. Payroll account mapping and related configuration are in Accounting → Setup.'],
        ['keywords' => ['report', 'export report', 'download report'], 'answer' => 'Open Reports for operational and landlord reports. Use Analytics for collection rate, vacancy, arrears, maintenance, and tenant reliability trends. Many report pages provide date filters and export actions.'],
        ['keywords' => ['sms', 'email tenant', 'message tenant', 'communication template'], 'answer' => 'Send and review messages in Communications. Manage message templates under Communications → Templates; provider setup and SMS credits are under Settings → Workspace & messaging / SMS provider.'],
        ['keywords' => ['user access', 'role', 'permission', 'invite user', 'team member'], 'answer' => 'Manage team members, roles, and permissions in Settings → People & access. A user may not see a workspace when their role lacks its required permissions.'],
        ['keywords' => ['custom field', 'workflow', 'form setup', 'configure form'], 'answer' => 'Open Settings → System setup to configure application behavior, forms and custom fields, workflows, templates, and role access. Some system setup areas require settings management permission.'],
        ['keywords' => ['bank import', 'bank statement', 'reconcile bank', 'statement import'], 'answer' => 'Import and reconcile statements from Payments → Bank statements / Imports. Bank connection and import defaults are configured in Settings → Payments & imports.'],
        ['keywords' => ['branding', 'logo', 'company name', 'workspace appearance'], 'answer' => 'Update the workspace identity and appearance under Settings → Workspace & messaging → Branding. Regional settings and currency are in Settings → Region & currency.'],
        ['keywords' => ['search', 'find record', 'global search'], 'answer' => 'Use Overview → Search to find records across the property workspace. You can also search within the relevant tenant, property, payment, or maintenance register.'],
        ['keywords' => ['activity log', 'audit trail', 'who changed'], 'answer' => 'Review configuration and user activity in Settings → Activity & audit. Accounting audit controls and transaction history are under Accounting → Controls.'],
        ['keywords' => ['getting started', 'initial setup', 'setup system', 'setup workspace', 'first setup'], 'answer' => 'For an agent workspace, set up the essentials in this order: (1) Settings → Workspace & messaging and Region & currency; (2) Settings → People & access, roles, and permissions; (3) Portfolio → Properties, Units, Landlords, and ownership links; (4) set property charge templates/rates on each property; (5) add tenants and leases; (6) configure deposits, expenses, commission, and automation under Settings → Fees & rules; (7) configure payment channels/imports; (8) review invoices, receipts, utilities, and reports. Menu access depends on the user’s role.'],
        ['keywords' => ['landlord setup', 'onboard landlord', 'add landlord', 'landlord account'], 'answer' => 'Agents add the owner record under Portfolio → Landlords, then link it to the relevant property and set ownership shares. To give the owner portal access, use Portfolio → Landlord links and invite/link the landlord user. The landlord can then review properties, earnings, statements, reports, maintenance, documents, and notifications in the landlord portal.'],
        ['keywords' => ['landlord portal', 'landlord login', 'landlord see', 'landlord access'], 'answer' => 'Landlords use their landlord portal to review their portfolio and property details, leases, vacancies, earnings/remittances, income and expense reports, rent roll, arrears, owner statements, maintenance, documents, and notifications. Agents manage the owner record and portal link from Portfolio → Landlords / Landlord links.'],
        ['keywords' => ['landlord payout', 'payout account', 'bank account landlord', 'withdraw earnings', 'remittance'], 'answer' => 'A landlord updates payout details in the landlord portal under Earnings → Payout settings. Earnings, remittances, payout history, and remittance proof are under Earnings. Agents should confirm the landlord is linked to the correct property and ownership share.'],
        ['keywords' => ['owner statement', 'landlord statement', 'statement landlord'], 'answer' => 'Landlords can review and export their owner statement in the landlord portal under Reports → Owner statement. Agents can review owner balances and financial performance under Financials → Owner balances and Reports.'],
        ['keywords' => ['tenant portal', 'tenant login', 'tenant access'], 'answer' => 'Tenants use the tenant portal to view invoices, pay rent, download receipts, check their statement and lease, submit maintenance reports or requests, and read notices/announcements. Agents manage tenant details and lease access from Tenants & Leases → Directory and Leases.'],
        ['keywords' => ['tenant pay rent', 'pay rent online', 'tenant payment'], 'answer' => 'A tenant can pay from the tenant portal under Payments → Pay. They can check payment status/history and download receipts under Payments. Agents can record or reconcile payments in the agent Payments workspace.'],
        ['keywords' => ['tenant statement', 'tenant ledger', 'tenant balance'], 'answer' => 'Agents can review the tenant ledger from the tenant profile in Tenants & Leases → Directory. Tenants can view their own statement in the tenant portal under Statement. For agent-side arrears across tenants, open Collections → Arrears.'],
        ['keywords' => ['tenant maintenance', 'tenant repair request', 'report repair'], 'answer' => 'A tenant submits a repair from the tenant portal under Maintenance or Requests. Agents triage and assign it in Maintenance → Requests, then track the work and cost in Maintenance → Jobs/Costs.'],
        ['keywords' => ['add tenant', 'register tenant', 'onboard tenant'], 'answer' => 'Create the resident in Tenants & Leases → Directory, assign the unit/property, then create or attach the lease under Tenants & Leases → Leases. Record opening balances or deposit details in the relevant tenant/lease and collections workflows before billing.'],
        ['keywords' => ['move in', 'tenant move in', 'move out', 'tenant exit'], 'answer' => 'Record tenant move-ins and move-outs under Tenants & Leases → Move-ins/out. Review the tenant’s lease, final charges, payments, and deposit balance as part of the move workflow.'],
        ['keywords' => ['lease rent', 'change rent', 'rent amount', 'lease terms'], 'answer' => 'Open Tenants & Leases → Leases and edit the relevant lease to manage rent amount, dates, billing terms, and renewal details. Review resulting bills in Collections → Invoices & billing.'],
        ['keywords' => ['late fee', 'penalty', 'rent penalty'], 'answer' => 'Configure penalty rules under Settings → Fees & rules → Automation/Rules, then review assessed penalties under Collections → Penalties. Check the tenant ledger and invoice before applying or reversing a charge.'],
        ['keywords' => ['utility rate', 'utility setup', 'meter setup', 'water charge'], 'answer' => 'Configure the property’s utility charge rates on Portfolio → Properties → Edit. Use Collections → Utilities for meter readings, billing periods, generated utility charge lines, utility ledger, and reconciliation.'],
        ['keywords' => ['tenant credit apply', 'apply credit', 'credit invoice', 'advance rent'], 'answer' => 'Agents review tenant advance credits in Collections → Tenant credits and apply/reconcile them against the tenant’s balance or invoices from the tenant/payment workflow. A receipt is a payment transaction; an advance credit is a balance available to apply.'],
        ['keywords' => ['deposit tenant', 'tenant deposit balance', 'refund deposit'], 'answer' => 'Configure deposit types in Settings → Fees & rules → Deposit rules. Record and review the tenant’s deposit against their lease/ledger, and follow the deposit workflow when refunding or applying it at move-out.'],
        ['keywords' => ['property expense rule', 'expense rule', 'recurring expense'], 'answer' => 'Set reusable expense definitions and property expense rules in Settings → Fees & rules → Expenses. Record and review actual expenses in Accounting → Expenses; vendor invoices are under Suppliers → Bills.'],
        ['keywords' => ['commission rate', 'management fee', 'agent commission'], 'answer' => 'Configure commission rules in Settings → Fees & rules → Commission. Review earnings and commission calculations under Financials → Earnings & commission.'],
        ['keywords' => ['mpesa setup', 'configure mpesa', 'payment integration', 'payment channel'], 'answer' => 'Configure M-Pesa and payment integrations in Settings → Payments & imports. Use Payments → M-Pesa inbox, Payment activity, and Unmatched to review incoming transactions and allocate them.'],
        ['keywords' => ['bank statement import', 'import transactions', 'bank reconciliation'], 'answer' => 'Upload bank statements from Payments → Statement uploads, then review and match transactions in Payments → Unmatched/Payment activity. Connection settings and import defaults are under Settings → Payments & imports → Bank sync.'],
        ['keywords' => ['tenant notice', 'send notice', 'notice tenant'], 'answer' => 'Create and track tenant notices under Tenants & Leases → Notices. Tenants can read portal notices and announcements in their tenant portal.'],
        ['keywords' => ['send rent reminder', 'rent reminder', 'automate reminder'], 'answer' => 'Configure reminder stages and message content under Communications → Rent reminder stages. Set up templates and schedules in Communications → Templates/Schedules, and check provider setup under Settings → Workspace & messaging.'],
        ['keywords' => ['listing website', 'advertise vacancy', 'publish vacancy', 'property listing photos'], 'answer' => 'Prepare vacancy photos and listing details in Listings → Setup or Vacant units, publish/manage ads under Listings → Live ads, then follow leads and applications in the same Listings workspace.'],
        ['keywords' => ['approve maintenance', 'maintenance approval', 'repair approval'], 'answer' => 'Agents review and assign requests under Maintenance → Requests and track approved work under Jobs. Landlords can review maintenance in their portal and approve jobs when approval is requested.'],
        ['keywords' => ['vendor bill', 'supplier invoice', 'pay vendor'], 'answer' => 'Maintain supplier details under Suppliers → Directory and review vendor invoices under Suppliers → Bills. Link a bill to the relevant property/job and follow the accounting approval and payment workflow used by your workspace.'],
        ['keywords' => ['create user', 'invite agent', 'staff account', 'team access'], 'answer' => 'An authorized administrator manages team accounts under Settings → People & access → Users & roles. Assign the role and permissions the person needs; workspace menus are filtered by access.'],
        ['keywords' => ['customize fields', 'add fields', 'custom fields property', 'custom fields tenant'], 'answer' => 'Use Settings → System setup → Field modules to configure custom fields for properties, units, landlords, tenants, leases, applications, maintenance, vendors, invoices, notices, and movements.'],
        ['keywords' => ['workflow setup', 'automation workflow', 'system template'], 'answer' => 'Open Settings → System setup → Workflows or Templates to configure workspace processes and reusable templates. Settings management permission is required for system setup.'],
        ['keywords' => ['change currency', 'currency region', 'timezone'], 'answer' => 'Change currency and regional preferences under Settings → Workspace & messaging → Region & currency. Some region settings require settings management permission.'],
        ['keywords' => ['e tims', 'etims invoice', 'kra invoice'], 'answer' => 'Configure eTIMS in Settings → Payments & imports → eTIMS, then monitor invoice submissions and statuses under Payments → eTIMS.'],
        ['keywords' => ['financial report', 'trial balance', 'income statement', 'balance sheet'], 'answer' => 'Use Accounting → Reports for trial balance, income statement, balance sheet, aged receivables/payables, and deposit liability. Use Reports or Financials for operational and owner reporting.'],
        ['keywords' => ['change password landlord', 'landlord notification', 'landlord preferences'], 'answer' => 'Landlords manage their password, profile/settings, and notification preferences from Settings in the landlord portal. Agents can use the landlord link/access management screen to help restore portal access.'],
        ['keywords' => ['tenant notification', 'tenant announcement', 'tenant preferences'], 'answer' => 'Tenants can review notifications and announcements in their portal and manage available notification preferences from their account. Agents publish notices from Tenants & Leases → Notices or Communications.'],
    ];

    public function answer(string $question): ?string
    {
        $question = mb_strtolower(preg_replace('/[^\pL\pN]+/u', ' ', $question) ?? '');
        $best = null;
        $bestScore = 0;

        foreach (self::FAQS as $faq) {
            $score = 0;
            foreach ($faq['keywords'] as $phrase) {
                $phrase = mb_strtolower(preg_replace('/[^\pL\pN]+/u', ' ', $phrase) ?? '');
                if ($phrase !== '' && str_contains($question, $phrase)) {
                    $score = max($score, count(explode(' ', $phrase)) * 2 + 1);
                }
            }
            if ($score > $bestScore) {
                $best = $faq['answer'];
                $bestScore = $score;
            }
        }

        if ($best !== null) {
            return $best;
        }

        // Use the current role-filtered navigation as a live directory so newly
        // added workspaces and tabs remain discoverable without duplicating them here.
        foreach (\App\Support\Property\PropertyNavigation::agentWorkspaces(auth()->user()) as $workspace) {
            $workspaceLabel = mb_strtolower((string) ($workspace['label'] ?? ''));
            if ($workspaceLabel !== '' && str_contains($question, mb_strtolower($workspaceLabel))) {
                return 'Open '.$workspaceLabel.' from the main navigation. Available sections depend on your role and permissions.';
            }

            foreach (\App\Support\Property\PropertyWorkspaceTabs::tabsFor((string) ($workspace['key'] ?? ''), auth()->user()) as $tab) {
                $tabLabel = mb_strtolower((string) ($tab['label'] ?? ''));
                if ($tabLabel !== '' && str_contains($question, $tabLabel)) {
                    return 'Open '.$workspaceLabel.' → '.$tabLabel.' from the main navigation. Available sections depend on your role and permissions.';
                }
            }
        }

        return null;
    }
}
