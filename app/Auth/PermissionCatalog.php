<?php

namespace App\Auth;

final class PermissionCatalog
{
    /** @return array<string, array{module: string, label: string, description: string}> */
    public static function all(): array
    {
        return [
            'dashboard.view' => ['module' => 'Dashboard', 'label' => 'View dashboard', 'description' => 'View permitted workspace activity.'],
            'mboq.items.view' => ['module' => 'MBOQ', 'label' => 'View items', 'description' => 'View the master item catalog.'],
            'mboq.items.create' => ['module' => 'MBOQ', 'label' => 'Create items', 'description' => 'Create catalog items.'],
            'mboq.items.update' => ['module' => 'MBOQ', 'label' => 'Update items', 'description' => 'Edit catalog items.'],
            'mboq.items.archive' => ['module' => 'MBOQ', 'label' => 'Archive items', 'description' => 'Archive catalog items.'],
            'mboq.catalog_reference.view' => ['module' => 'MBOQ', 'label' => 'View categories and billing units', 'description' => 'View category and billing unit reference data.'],
            'mboq.rates.view' => ['module' => 'MBOQ', 'label' => 'View rates', 'description' => 'View current and historical rate information.'],
            'mboq.rates.edit' => ['module' => 'MBOQ', 'label' => 'Propose rates', 'description' => 'Propose selling-rate changes.'],
            'mboq.rates.approve' => ['module' => 'MBOQ', 'label' => 'Approve rates', 'description' => 'Approve reviewed selling rates.'],
            'mboq.rates.unlock' => ['module' => 'MBOQ', 'label' => 'Unlock rates', 'description' => 'Unlock manually protected rates.'],
            'mboq.sources.review' => ['module' => 'Sources', 'label' => 'Review sources', 'description' => 'Review source records.'],
            'resources.view' => ['module' => 'Resources', 'label' => 'View resources', 'description' => 'View approved internal reference documents.'],
            'resources.manage' => ['module' => 'Resources', 'label' => 'Manage resources', 'description' => 'Upload and manage internal reference documents.'],
            'quotations.view_own' => ['module' => 'Quotations', 'label' => 'View own quotations', 'description' => 'View quotations assigned to this user.'],
            'quotations.view_all' => ['module' => 'Quotations', 'label' => 'View all quotations', 'description' => 'View all permitted quotations.'],
            'quotations.create' => ['module' => 'Quotations', 'label' => 'Create quotations', 'description' => 'Create quotation drafts.'],
            'quotations.edit_own' => ['module' => 'Quotations', 'label' => 'Edit own quotations', 'description' => 'Edit own draft quotations.'],
            'quotations.edit_all' => ['module' => 'Quotations', 'label' => 'Edit all quotations', 'description' => 'Edit all permitted draft quotations.'],
            'quotations.override_rate' => ['module' => 'Quotations', 'label' => 'Override quotation rates', 'description' => 'Override a catalog rate on a quotation.'],
            'quotations.review' => ['module' => 'Quotations', 'label' => 'Review quotations', 'description' => 'Review quotations.'],
            'quotations.approve' => ['module' => 'Quotations', 'label' => 'Approve quotations', 'description' => 'Approve quotations.'],
            'quotations.approve_own' => ['module' => 'Quotations', 'label' => 'Approve own quotations', 'description' => 'Allow the quotation creator to approve their own quotations.'],
            'quotations.drafts.delete' => ['module' => 'Quotations', 'label' => 'Delete working drafts', 'description' => 'Delete own or otherwise permitted uncommitted quotation drafts.'],
            'quotations.revise' => ['module' => 'Quotations', 'label' => 'Create revisions', 'description' => 'Create a quotation revision.'],
            'quotations.change_status' => ['module' => 'Quotations', 'label' => 'Change quotation status', 'description' => 'Change a quotation commercial status.'],
            'quotations.download' => ['module' => 'Quotations', 'label' => 'Download quotations', 'description' => 'Download permitted quotation documents.'],
            'quotations.members.manage' => ['module' => 'Quotations', 'label' => 'Manage quotation members', 'description' => 'Grant and revoke quotation access for team members.'],
            'purchase_orders.view' => ['module' => 'Purchase orders', 'label' => 'View purchase orders', 'description' => 'View purchase-order records.'],
            'purchase_orders.create' => ['module' => 'Purchase orders', 'label' => 'Create purchase orders', 'description' => 'Create purchase-order records.'],
            'purchase_orders.amend' => ['module' => 'Purchase orders', 'label' => 'Amend purchase orders', 'description' => 'Amend purchase-order records.'],
            'purchase_orders.download' => ['module' => 'Purchase orders', 'label' => 'Download purchase orders', 'description' => 'Download internal purchase-order record documents.'],
            'add_po_details' => ['module' => 'Purchase orders', 'label' => 'Add PO details', 'description' => 'Record customer PO information and upload its document.'],
            'view_po_details' => ['module' => 'Purchase orders', 'label' => 'View PO details', 'description' => 'View customer PO details and its private document.'],
            'edit_po_details' => ['module' => 'Purchase orders', 'label' => 'Edit PO details', 'description' => 'Edit PO details before approval.'],
            'submit_po_for_approval' => ['module' => 'Purchase orders', 'label' => 'Submit PO for approval', 'description' => 'Submit a recorded PO for approval.'],
            'approve_po' => ['module' => 'Purchase orders', 'label' => 'Approve PO', 'description' => 'Approve a submitted PO.'],
            'reject_po' => ['module' => 'Purchase orders', 'label' => 'Reject PO', 'description' => 'Reject a submitted PO.'],
            'return_po_for_correction' => ['module' => 'Purchase orders', 'label' => 'Return PO for correction', 'description' => 'Return a submitted PO for correction.'],
            'self_approve_po' => ['module' => 'Purchase orders', 'label' => 'Self approve PO', 'description' => 'Allow approval of a PO created or submitted by the same user.'],
            'manage_po_settings' => ['module' => 'Purchase orders', 'label' => 'Manage PO settings', 'description' => 'Configure purchase-order module settings.'],
            'invoices.view' => ['module' => 'Invoices', 'label' => 'View RA bills', 'description' => 'View running-account bills and the billing workspace.'],
            'invoices.create' => ['module' => 'Invoices', 'label' => 'Create RA bills', 'description' => 'Create running-account bill drafts against an approved purchase order.'],
            'invoices.edit' => ['module' => 'Invoices', 'label' => 'Edit own RA bills', 'description' => 'Edit own or assigned running-account bill drafts.'],
            'invoices.edit_all' => ['module' => 'Invoices', 'label' => 'Edit all RA bills', 'description' => 'Edit all permitted running-account bill drafts.'],
            'invoices.submit' => ['module' => 'Invoices', 'label' => 'Submit RA bills', 'description' => 'Submit a running-account bill for review.'],
            'invoices.review' => ['module' => 'Invoices', 'label' => 'Review RA bills', 'description' => 'Review submitted running-account bills.'],
            'invoices.approve' => ['module' => 'Invoices', 'label' => 'Approve RA bills', 'description' => 'Approve reviewed running-account bills.'],
            'invoices.self_approve' => ['module' => 'Invoices', 'label' => 'Self approve RA bills', 'description' => 'Allow approval of a running-account bill created or submitted by the same user.'],
            'invoices.certify' => ['module' => 'Invoices', 'label' => 'Certify RA bills', 'description' => 'Record certified quantities and deductions on a running-account bill.'],
            'invoices.invoice_issue' => ['module' => 'Invoices', 'label' => 'Issue tax invoices', 'description' => 'Issue tax invoices against certified billing.'],
            'invoices.receipt_entry' => ['module' => 'Invoices', 'label' => 'Record receipts', 'description' => 'Record customer receipts and allocations.'],
            'invoices.download' => ['module' => 'Invoices', 'label' => 'Download RA documents', 'description' => 'Download permitted running-account bill and invoice documents.'],
            'invoices.manage_settings' => ['module' => 'Invoices', 'label' => 'Manage invoice settings', 'description' => 'Configure invoice and RA-billing module settings.'],
            'clients.view' => ['module' => 'Clients', 'label' => 'View clients', 'description' => 'View client records.'],
            'clients.manage' => ['module' => 'Clients', 'label' => 'Manage clients', 'description' => 'Create and update client records.'],
            'blog.view' => ['module' => 'Blog', 'label' => 'View blog posts', 'description' => 'View posts on the company website, including drafts.'],
            'blog.write' => ['module' => 'Blog', 'label' => 'Write blog posts', 'description' => 'Create and edit drafts for the company website.'],
            'blog.publish' => ['module' => 'Blog', 'label' => 'Publish blog posts', 'description' => 'Publish posts on the company website and change posts that are already public.'],
            'blog.delete' => ['module' => 'Blog', 'label' => 'Delete blog posts', 'description' => 'Move posts on the company website to Trash.'],
            'marketing.view' => ['module' => 'Elite Marketing', 'label' => 'View campaigns', 'description' => 'View campaigns, their progress and previews.'],
            'marketing.contacts.view' => ['module' => 'Elite Marketing', 'label' => 'View contact lists', 'description' => 'View marketing lists, contacts and opt-outs.'],
            'marketing.contacts.manage' => ['module' => 'Elite Marketing', 'label' => 'Manage contact lists', 'description' => 'Create lists, import and edit contacts, and record opt-outs.'],
            'marketing.contacts.export' => ['module' => 'Elite Marketing', 'label' => 'Export contacts', 'description' => 'Download marketing contacts and campaign results.'],
            'marketing.campaigns.edit' => ['module' => 'Elite Marketing', 'label' => 'Write campaigns', 'description' => 'Create and edit campaign drafts.'],
            'marketing.campaigns.send' => ['module' => 'Elite Marketing', 'label' => 'Send campaigns', 'description' => 'Schedule, start, pause, resume, stop and retry campaigns.'],
            'marketing.logs.view' => ['module' => 'Elite Marketing', 'label' => 'View marketing logs', 'description' => 'View and export the record of sending attempts.'],
            'marketing.settings.manage' => ['module' => 'Elite Marketing', 'label' => 'Manage marketing settings', 'description' => 'Change sending accounts and pacing, send tests and clear old logs.'],
            'data.import' => ['module' => 'Administration', 'label' => 'Import data', 'description' => 'Import supported data modules through the data transfer wizard.'],
            'data.export' => ['module' => 'Administration', 'label' => 'Export data', 'description' => 'Export permission-scoped records through the data transfer wizard.'],
            'administration.users.manage' => ['module' => 'Administration', 'label' => 'Manage users', 'description' => 'Review accounts, account states, and role assignments.'],
            'administration.roles.manage' => ['module' => 'Administration', 'label' => 'Manage roles', 'description' => 'Create roles and assign permissions.'],
            'administration.permissions.manage' => ['module' => 'Administration', 'label' => 'Manage permission overrides', 'description' => 'Manage direct per-user permission overrides.'],
            'administration.smtp.manage' => ['module' => 'Administration', 'label' => 'Manage SMTP', 'description' => 'Manage email delivery settings (Phase 3).'],
            'administration.redis.manage' => ['module' => 'Administration', 'label' => 'Manage Redis', 'description' => 'Manage optional Redis settings (Phase 3).'],
            'administration.audit.view' => ['module' => 'Administration', 'label' => 'View audit logs', 'description' => 'View searchable audit events (Phase 3).'],
            'administration.system.manage' => ['module' => 'Administration', 'label' => 'Manage system settings', 'description' => 'Manage application system settings.'],
        ];
    }

    /** @return list<string> */
    public static function protectedSuperAdminPermissions(): array
    {
        return ['administration.users.manage', 'administration.roles.manage', 'administration.permissions.manage', 'administration.system.manage'];
    }
}
