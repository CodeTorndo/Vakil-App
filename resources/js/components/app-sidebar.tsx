import { NavMain } from '@/components/nav-main';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader } from '@/components/ui/sidebar';
import { useBrand } from '@/contexts/BrandContext';
import { useLayout } from '@/contexts/LayoutContext';
import { useSidebarSettings } from '@/contexts/SidebarContext';
import { type NavItem } from '@/types';
import { hasPermission } from '@/utils/authorization';
import { getImagePath } from '@/utils/helpers';
import { Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    Bell,
    BookOpen,
    Briefcase,
    Building2,
    Calendar,
    CalendarDays,
    CheckSquare,
    CreditCard,
    DollarSign,
    FileText,
    Gift,
    Image,
    LayoutGrid,
    Mail,
    MessageSquare,
    Palette,
    Settings,
    UserCheck,
    Users,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

export function AppSidebar() {
    const { t, i18n } = useTranslation();
    const { auth } = usePage().props as any;
    const userRole = auth.user?.type || auth.user?.role;
    const permissions = auth?.permissions || [];

    const getSuperAdminNavItems = (): NavItem[] => [
        {
            title: t('Dashboard'),
            href: route('dashboard'),
            icon: LayoutGrid,
        },
        {
            title: t('Companies'),
            href: route('companies.index'),
            icon: Briefcase,
        },
        {
            title: t('Media Library'),
            href: route('media-library'),
            icon: Image,
        },
        {
            title: t('Plans'),
            icon: CreditCard,
            children: [
                {
                    title: t('Plans'),
                    href: route('plans.index'),
                },
                {
                    title: t('Plan Request'),
                    href: route('plan-requests.index'),
                },
                {
                    title: t('Plan Orders'),
                    href: route('plan-orders.index'),
                },
            ],
        },
        {
            title: t('Coupons'),
            href: route('coupons.index'),
            icon: Settings,
        },
        {
            title: t('Currency'),
            href: route('currencies.index'),
            icon: DollarSign,
        },
        {
            title: t('Referral Program'),
            href: route('referral.index'),
            icon: Gift,
        },
        {
            title: t('Landing Page'),
            icon: Palette,
            children: [
                {
                    title: t('Landing Page'),
                    href: route('landing-page'),
                },
                {
                    title: t('Custom Pages'),
                    href: route('landing-page.custom-pages.index'),
                },
                {
                    title: t('Contact Inquiries'),
                    href: route('contact-us.index')
                },
                {
                    title: t('Newsletter'),
                    href: route('newsletter.index')
                },
            ],
        },
        {
            title: t('Email Templates'),
            href: route('email-templates.index'),
            icon: Mail,
        },
        {
            title: t('Settings'),
            href: route('settings'),
            icon: Settings,
        },
    ];

    const getCompanyNavItems = (): NavItem[] => {
        const items: NavItem[] = [];

        if (hasPermission(permissions, 'manage-dashboard')) {
            items.push({
                title: t('Dashboard'),
                href: route('dashboard'),
                icon: LayoutGrid,
            });
        }
        if (hasPermission(permissions, 'manage-dashboard') && auth.user?.type === 'company') {
            items.push({
                title: t('Analytics & Reports'),
                href: route('analytics.index'),
                icon: BarChart3,
            });
        }


        const staffChildren = [];
        if (hasPermission(permissions, 'manage-users')) {
            staffChildren.push({
                title: t('Members'),
                href: route('users.index'),
            });
        }
        if (hasPermission(permissions, 'manage-roles')) {
            staffChildren.push({
                title: t('Roles'),
                href: route('roles.index'),
            });
        }
        if (staffChildren.length > 0) {
            items.push({
                title: t('Team Members'),
                icon: Users,
                children: staffChildren,
            });
        }

        const advocateChildren = [];
        if (hasPermission(permissions, 'manage-company-profiles')) {
            advocateChildren.push({
                title: t('Company Profile'),
                href: route('advocate.company-profiles.index'),
            });
        }
        if (advocateChildren.length > 0) {
            items.push({
                title: t('Advocate'),
                icon: Building2,
                children: advocateChildren,
            });
        }

        const caseChildren = [];
        const caseSetupChildren = [];
        if (hasPermission(permissions, 'manage-case-types')) {
            caseSetupChildren.push({
                title: t('Case Types'),
                href: route('cases.case-types.index'),
            });
        }
        if (hasPermission(permissions, 'manage-case-statuses')) {
            caseSetupChildren.push({
                title: t('Case Statuses'),
                href: route('cases.case-statuses.index'),
            });
        }
        if (hasPermission(permissions, 'manage-event-types')) {
            caseSetupChildren.push({
                title: t('Event Types'),
                href: route('advocate.event-types.index'),
            });
        }
        if (hasPermission(permissions, 'manage-hearing-types')) {
            caseSetupChildren.push({
                title: t('Hearing Types'),
                href: route('hearing-types.index'),
            });
        }
        if (caseSetupChildren.length > 0) {
            caseChildren.push({
                title: t('Case Setup'),
                children: caseSetupChildren,
            });
        }
        if (hasPermission(permissions, 'manage-cases')) {
            caseChildren.push({
                title: t('Cases'),
                href: route('cases.index'),
            });
        }
        if (hasPermission(permissions, 'manage-hearings')) {
            caseChildren.push({
                title: t('Hearings'),
                href: route('hearings.index'),
            });
        }
        if (caseChildren.length > 0) {
            items.push({
                title: t('Case Management'),
                icon: Briefcase,
                children: caseChildren,
            });
        }

        const courtScheduleChildren = [];
        const setupChildren = [];
        if (hasPermission(permissions, 'manage-court-types')) {
            setupChildren.push({
                title: t('Court Types'),
                href: route('advocate.court-types.index'),
            });
        }
        if (setupChildren.length > 0) {
            courtScheduleChildren.push({
                title: t('Court Setup'),
                children: setupChildren,
            });
        }
        if (hasPermission(permissions, 'manage-courts')) {
            courtScheduleChildren.push({
                title: t('Courts'),
                href: route('courts.index'),
            });
        }
        if (hasPermission(permissions, 'manage-judges')) {
            courtScheduleChildren.push({
                title: t('Judges'),
                href: route('judges.index'),
            });
        }
        if (courtScheduleChildren.length > 0) {
            items.push({
                title: t('Court Schedule'),
                icon: Calendar,
                children: courtScheduleChildren,
            });
        }

        const clientChildren = [];
        const clientSetupChildren = [];
        if (hasPermission(permissions, 'manage-client-types')) {
            clientSetupChildren.push({
                title: t('Client Types'),
                href: route('clients.client-types.index'),
            });
        }
        if (hasPermission(permissions, 'manage-document-types')) {
            clientSetupChildren.push({
                title: t('Document Types'),
                href: route('advocate.document-types.index'),
            });
        }
        // if (hasPermission(permissions, 'manage-client-billing-currencies')) {
        //     clientSetupChildren.push({
        //         title: t('Billing Currencies'),
        //         href: route('client-billing-currencies.index'),
        //     });
        // }
        if (clientSetupChildren.length > 0) {
            clientChildren.push({
                title: t('Client Setup'),
                children: clientSetupChildren,
            });
        }
        if (hasPermission(permissions, 'manage-clients')) {
            clientChildren.push({
                title: t('Clients'),
                href: route('clients.index'),
            });
        }
        if (hasPermission(permissions, 'manage-client-documents')) {
            clientChildren.push({
                title: t('Documents'),
                href: route('clients.documents.index'),
            });
        }
        // if (hasPermission(permissions, 'manage-client-billing')) {
        //     clientChildren.push({
        //         title: t('Billing'),
        //         href: route('clients.billing.index'),
        //     });
        // }
        if (clientChildren.length > 0) {
            items.push({
                title: t('Client Management'),
                icon: UserCheck,
                children: clientChildren,
            });
        }

        const billingChildren = [];
        const billingSetupChildren = [];
        if (hasPermission(permissions, 'manage-expense-categories')) {
            billingSetupChildren.push({
                title: t('Expense Categories'),
                href: route('billing.expense-categories.index'),
            });
        }
        if (billingSetupChildren.length > 0) {
            billingChildren.push({
                title: t('Billing Setup'),
                children: billingSetupChildren,
            });
        }
        // if (hasPermission(permissions, 'manage-billing-rates')) {
        //     billingChildren.push({
        //         title: t('Billing Rates'),
        //         href: route('billing.billing-rates.index'),
        //     });
        // }
        if (hasPermission(permissions, 'manage-time-entries')) {
            billingChildren.push({
                title: t('Time Entries'),
                href: route('billing.time-entries.index'),
            });
        }

        if (hasPermission(permissions, 'manage-expenses')) {
            billingChildren.push({
                title: t('Expenses'),
                href: route('billing.expenses.index'),
            });
        }
        if (hasPermission(permissions, 'manage-invoices')) {
            billingChildren.push({
                title: t('Invoices'),
                href: route('billing.invoices.index'),
            });
        }
        if (hasPermission(permissions, 'manage-payments')) {
            billingChildren.push({
                title: t('Payments'),
                href: route('billing.payments.index'),
            });
        }
        if (billingChildren.length > 0) {
            items.push({
                title: t('Billing & Invoicing'),
                icon: DollarSign,
                children: billingChildren,
            });
        }

        const taskChildren = [];
        const taskSetupChildren = [];
        if (hasPermission(permissions, 'manage-task-types')) {
            taskSetupChildren.push({
                title: t('Task Types'),
                href: route('tasks.task-types.index'),
            });
        }
        if (hasPermission(permissions, 'manage-task-statuses')) {
            taskSetupChildren.push({
                title: t('Task Statuses'),
                href: route('tasks.task-statuses.index'),
            });
        }
        if (taskSetupChildren.length > 0) {
            taskChildren.push({
                title: t('Task Setup'),
                children: taskSetupChildren,
            });
        }
        if (hasPermission(permissions, 'manage-tasks')) {
            taskChildren.push({
                title: t('Tasks'),
                href: route('tasks.index'),
            });
        }
        if (hasPermission(permissions, 'manage-task-comments')) {
            taskChildren.push({
                title: t('Comments'),
                href: route('tasks.task-comments.index'),
            });
        }
        if (taskChildren.length > 0) {
            items.push({
                title: t('Task & Workflow'),
                icon: CheckSquare,
                children: taskChildren,
            });
        }

        if (hasPermission(permissions, 'manage-calendar')) {
            items.push({
                title: t('Calendar'),
                href: route('calendar.index'),
                icon: CalendarDays,
            });
        }

        const researchChildren = [];
        const researchSetupChildren = [];
        if (hasPermission(permissions, 'manage-research-types')) {
            researchSetupChildren.push({
                title: t('Research Types'),
                href: route('legal-research.research-types.index'),
            });
        }
        if (hasPermission(permissions, 'manage-practice-areas')) {
            researchSetupChildren.push({
                title: t('Practice Areas'),
                href: route('advocate.practice-areas.index'),
            });
        }
        if (hasPermission(permissions, 'manage-research-categories')) {
            researchSetupChildren.push({
                title: t('Research Categories'),
                href: route('legal-research.categories.index'),
            });
        }
        if (researchSetupChildren.length > 0) {
            researchChildren.push({
                title: t('Research Setup'),
                children: researchSetupChildren,
            });
        }
        if (hasPermission(permissions, 'manage-research-projects')) {
            researchChildren.push({
                title: t('Research Projects'),
                href: route('legal-research.projects.index'),
            });
        }
        if (hasPermission(permissions, 'manage-research-sources')) {
            researchChildren.push({
                title: t('Research Sources'),
                href: route('legal-research.sources.index'),
            });
        }
        if (hasPermission(permissions, 'manage-knowledge-articles')) {
            researchChildren.push({
                title: t('Knowledge Article'),
                href: route('legal-research.knowledge.index'),
            });
        }
        if (hasPermission(permissions, 'manage-legal-precedents')) {
            researchChildren.push({
                title: t('Legal Precedents'),
                href: route('legal-research.precedents.index'),
            });
        }
        if (researchChildren.length > 0) {
            items.push({
                title: t('Legal Research'),
                icon: BookOpen,
                children: researchChildren,
            });
        }

        const documentChildren = [];
        const documentSetupChildren = [];
        if (hasPermission(permissions, 'manage-document-categories')) {
            documentSetupChildren.push({
                title: t('Categories'),
                href: route('document-management.categories.index'),
            });
        }
        if (documentSetupChildren.length > 0) {
            documentChildren.push({
                title: t('Document Setup'),
                children: documentSetupChildren,
            });
        }
        if (hasPermission(permissions, 'manage-documents')) {
            documentChildren.push({
                title: t('Documents'),
                href: route('document-management.documents.index'),
            });
        }
        if (hasPermission(permissions, 'manage-document-versions')) {
            documentChildren.push({
                title: t('Versions'),
                href: route('document-management.versions.index'),
            });
        }
        // if (hasPermission(permissions, 'manage-document-permissions')) {
        //     documentChildren.push({
        //         title: t('Permissions'),
        //         href: route('document-management.permissions.index'),
        //     });
        // }
        if (hasPermission(permissions, 'manage-document-comments')) {
            documentChildren.push({
                title: t('Comments'),
                href: route('document-management.comments.index'),
            });
        }
        if (documentChildren.length > 0) {
            items.push({
                title: t('Document Management'),
                icon: FileText,
                children: documentChildren,
            });
        }

        const complianceChildren = [];
        const complianceSetupChildren = [];
        if (hasPermission(permissions, 'manage-compliance-categories')) {
            complianceSetupChildren.push({
                title: t('Compliance Categories'),
                href: route('compliance.categories.index'),
            });
        }
        if (hasPermission(permissions, 'manage-compliance-frequencies')) {
            complianceSetupChildren.push({
                title: t('Compliance Frequencies'),
                href: route('compliance.frequencies.index'),
            });
        }
        if (hasPermission(permissions, 'manage-risk-categories')) {
            complianceSetupChildren.push({
                title: t('Risk Categories'),
                href: route('compliance.risk-categories.index'),
            });
        }
        if (hasPermission(permissions, 'manage-audit-types')) {
            complianceSetupChildren.push({
                title: t('Compliance Audit Types'),
                href: route('compliance.audit-types.index'),
            });
        }
        if (complianceSetupChildren.length > 0) {
            complianceChildren.push({
                title: t('Compliance Setup'),
                children: complianceSetupChildren,
            });
        }
        if (hasPermission(permissions, 'manage-compliance-requirements')) {
            complianceChildren.push({
                title: t('Compliance Requirements'),
                href: route('compliance.requirements.index'),
            });
        }
        if (hasPermission(permissions, 'manage-professional-licenses')) {
            complianceChildren.push({
                title: t('Professional Licenses'),
                href: route('compliance.professional-licenses.index'),
            });
        }
        if (hasPermission(permissions, 'manage-cle-tracking')) {
            complianceChildren.push({
                title: t('CLE Tracking'),
                href: route('compliance.cle-tracking.index'),
            });
        }
        if (hasPermission(permissions, 'manage-regulatory-bodies')) {
            complianceChildren.push({
                title: t('Regulatory Bodies'),
                href: route('compliance.regulatory-bodies.index'),
            });
        }
        if (hasPermission(permissions, 'manage-risk-assessments')) {
            complianceChildren.push({
                title: t('Risk Assessments'),
                href: route('compliance.risk-assessments.index'),
            });
        }
        if (hasPermission(permissions, 'manage-compliance-audits')) {
            complianceChildren.push({
                title: t('Compliance Audits'),
                href: route('compliance.audits.index'),
            });
        }
        if (complianceChildren.length > 0) {
            items.push({
                title: t('Compliance & Regulatory'),
                icon: CheckSquare,
                children: complianceChildren,
            });
        }

        if (hasPermission(permissions, 'manage-messages')) {
            items.push({
                title: t('Communication'),
                icon: Mail,
                href: route('communication.messages.index'),
            });
        }

        if (hasPermission(permissions, 'manage-media')) {
            items.push({
                title: t('Media Library'),
                href: route('media-library'),
                icon: Image,
            });
        }

        // Plans section
        const planChildren = [];
        if (hasPermission(permissions, 'manage-plans')) {
            planChildren.push({
                title: t('Plans'),
                href: route('plans.index')
            });
        }

        if (hasPermission(permissions, 'manage-plan-requests')) {
            planChildren.push({
                title: t('Plan Requests'),
                href: route('plan-requests.index')
            });
        }

        if (hasPermission(permissions, 'manage-plan-orders')) {
            planChildren.push({
                title: t('Plan Orders'),
                href: route('plan-orders.index')
            });
        }

        if (planChildren.length > 0) {
            items.push({
                title: t('Plans'),
                icon: CreditCard,
                children: planChildren
            });
        }

        if (hasPermission(permissions, 'manage-referral')) {
            items.push({
                title: t('Referral Program'),
                href: route('referral.index'),
                icon: Gift,
            });
        }

        if (userRole === 'company') {
            items.push({
                title: t('Notification Templates'),
                href: route('notification-templates.index'),
                icon: Bell,
            });
        }

        if (hasPermission(permissions, 'manage-settings')) {
            items.push({
                title: t('Settings'),
                href: route('settings'),
                icon: Settings,
            });
        }

        return items;
    };

    const mainNavItems = userRole === 'superadmin' ? getSuperAdminNavItems() : getCompanyNavItems();
    const { position, effectivePosition } = useLayout();
    const { variant, collapsible, style } = useSidebarSettings();
    const { logoLight, logoDark, favicon, updateBrandSettings } = useBrand();
    const [sidebarStyle, setSidebarStyle] = useState({});

    useEffect(() => {
        if (style === 'colored') {
            setSidebarStyle({ backgroundColor: 'var(--primary)', color: 'white' });
        } else if (style === 'gradient') {
            setSidebarStyle({
                background: 'linear-gradient(to bottom, var(--primary), color-mix(in srgb, var(--primary), transparent 20%))',
                color: 'white',
            });
        } else {
            setSidebarStyle({});
        }
    }, [style]);

    const filteredNavItems = mainNavItems;

    const getFirstAvailableHref = () => {
        if (filteredNavItems.length === 0) return route('dashboard');
        const firstItem = filteredNavItems[0];
        if (firstItem.href) {
            return firstItem.href;
        } else if (firstItem.children && firstItem.children.length > 0) {
            return firstItem.children[0].href || route('dashboard');
        }
        return route('dashboard');
    };

    return (
        <Sidebar side={effectivePosition} collapsible={collapsible} variant={variant} className={style !== 'plain' ? 'sidebar-custom-style' : ''}>
            <SidebarHeader className={style !== 'plain' ? 'sidebar-styled' : ''} style={sidebarStyle}>
                <div className="flex items-center justify-center">
                    <Link href={getFirstAvailableHref()} className="flex items-center justify-center">
                        <div className="flex items-center group-data-[collapsible=icon]:hidden">
                            {(() => {
                                const isDark = document.documentElement.classList.contains('dark');
                                const currentLogo = isDark ? logoLight : logoDark;
                                const displayUrl = currentLogo ? getImagePath(currentLogo) : '';
                                return displayUrl ? (
                                    <img
                                        key={`${currentLogo}-${Date.now()}`}
                                        src={displayUrl}
                                        alt="Logo"
                                        className="w-auto transition-all duration-200"
                                        onError={() => updateBrandSettings({ [isDark ? 'logoLight' : 'logoDark']: '' })}
                                    />
                                ) : (
                                    <div className="flex h-12 items-center text-lg font-semibold tracking-tight text-inherit">WorkDo</div>
                                );
                            })()}
                        </div>
                        <div className="hidden h-8 w-8 group-data-[collapsible=icon]:block">
                            {(() => {
                                const displayFavicon = favicon ? getImagePath(favicon) : '';
                                return displayFavicon ? (
                                    <img
                                        key={`${favicon}-${Date.now()}`}
                                        src={displayFavicon}
                                        alt="Icon"
                                        className="h-8 w-8 transition-all duration-200"
                                        onError={() => updateBrandSettings({ favicon: '' })}
                                    />
                                ) : (
                                    <div className="h-8 w-8 bg-primary text-white rounded flex items-center justify-center font-bold shadow-sm">
                                        W
                                    </div>
                                );
                            })()}
                        </div>
                    </Link>
                </div>
            </SidebarHeader>
            <SidebarContent>
                <div style={sidebarStyle} className={`h-full ${style !== 'plain' ? 'sidebar-styled' : ''}`}>
                    <NavMain items={filteredNavItems} position={effectivePosition} />
                </div>
            </SidebarContent>
            <SidebarFooter></SidebarFooter>
        </Sidebar>
    );
}
