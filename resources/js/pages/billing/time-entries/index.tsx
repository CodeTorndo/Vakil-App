import { useState } from 'react';
import { PageTemplate } from '@/components/page-template';
import { usePage, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { hasPermission } from '@/utils/authorization';
import { CrudTable } from '@/components/CrudTable';
import { CrudFormModal } from '@/components/CrudFormModal';
import { CrudDeleteModal } from '@/components/CrudDeleteModal';
import { toast } from '@/components/custom-toast';
import { useTranslation } from 'react-i18next';
import { Pagination } from '@/components/ui/pagination';
import { SearchAndFilterBar } from '@/components/ui/search-and-filter-bar';
import { formatCurrency } from '@/utils/helpers';

export default function TimeEntries() {
  const { t } = useTranslation();
  const { auth, timeEntries, cases, users, filters: pageFilters = {} } = usePage().props as any;
  const permissions = auth?.permissions || [];

  // State
  const [searchTerm, setSearchTerm] = useState(pageFilters.search || '');
  const [selectedCase, setSelectedCase] = useState(pageFilters.case_id || 'all');
  const [selectedUser, setSelectedUser] = useState(pageFilters.user_id || 'all');
  const [selectedStatus, setSelectedStatus] = useState(pageFilters.status || 'all');
  const [selectedBillable, setSelectedBillable] = useState(pageFilters.is_billable || 'all');
  const [dateFrom, setDateFrom] = useState(pageFilters.date_from || '');
  const [dateTo, setDateTo] = useState(pageFilters.date_to || '');
  const [showFilters, setShowFilters] = useState(false);
  const [isFormModalOpen, setIsFormModalOpen] = useState(false);
  const [isDeleteModalOpen, setIsDeleteModalOpen] = useState(false);
  const [sortField, setSortField] = useState(pageFilters.sort_field || '');
  const [sortDirection, setSortDirection] = useState<'asc' | 'desc'>(pageFilters.sort_direction || 'asc');

  const [currentItem, setCurrentItem] = useState<any>(null);
  const [formMode, setFormMode] = useState<'create' | 'edit' | 'view'>('create');
  const [calculatedHours, setCalculatedHours] = useState<number | null>(null);

  // Check if any filters are active
  const hasActiveFilters = () => {
    return searchTerm !== '' || selectedCase !== 'all' || selectedUser !== 'all' ||
      selectedStatus !== 'all' || selectedBillable !== 'all' || dateFrom !== '' || dateTo !== '';
  };

  // Count active filters
  const activeFilterCount = () => {
    return (searchTerm ? 1 : 0) + (selectedCase !== 'all' ? 1 : 0) + (selectedUser !== 'all' ? 1 : 0) +
      (selectedStatus !== 'all' ? 1 : 0) + (selectedBillable !== 'all' ? 1 : 0) +
      (dateFrom ? 1 : 0) + (dateTo ? 1 : 0);
  };

  const handleSearch = (e: React.FormEvent) => {
    e.preventDefault();
    applyFilters();
  };

  const applyFilters = () => {
    router.get(route('billing.time-entries.index'), {
      page: 1,
      search: searchTerm || undefined,
      case_id: selectedCase !== 'all' ? selectedCase : undefined,
      user_id: selectedUser !== 'all' ? selectedUser : undefined,
      status: selectedStatus !== 'all' ? selectedStatus : undefined,
      is_billable: selectedBillable !== 'all' ? selectedBillable : undefined,
      date_from: dateFrom || undefined,
      date_to: dateTo || undefined,
      sort_field: sortField || undefined,
      sort_direction: sortDirection || undefined,
      per_page: pageFilters.per_page
    }, { preserveState: true, preserveScroll: true });
  };

  const handleAction = (action: string, item: any) => {
    // Convert boolean/numeric is_billable to string for form
    if (item) {
      const itemCopy = { ...item };
      if (typeof itemCopy.is_billable === 'boolean' || typeof itemCopy.is_billable === 'number') {
        itemCopy.is_billable = itemCopy.is_billable ? '1' : '0';
      }
      // Ensure case_id and user_id are strings for dependent dropdown
      if (itemCopy.case_id) {
        itemCopy.case_id = itemCopy.case_id.toString();
      }
      if (itemCopy.user_id) {
        itemCopy.user_id = itemCopy.user_id.toString();
      }
      setCurrentItem(itemCopy);
    } else {
      setCurrentItem(item);
    }

    switch (action) {
      case 'view':
        setFormMode('view');
        setIsFormModalOpen(true);
        break;
      case 'edit':
        setFormMode('edit');
        setIsFormModalOpen(true);
        break;
      case 'delete':
        setIsDeleteModalOpen(true);
        break;
      case 'approve':
        handleApprove(item);
        break;

    }
  };

  const handleAddNew = () => {
    setCurrentItem(null);
    setFormMode('create');
    setCalculatedHours(null);
    setIsFormModalOpen(true);
  };

  // Calculate hours from start and end time
  const calculateHours = (startTime: string, endTime: string): number | null => {
    if (!startTime || !endTime) return null;

    try {
      const [startHour, startMin] = startTime.split(':').map(Number);
      const [endHour, endMin] = endTime.split(':').map(Number);

      const startTotalMin = startHour * 60 + startMin;
      const endTotalMin = endHour * 60 + endMin;

      let diffMin = endTotalMin - startTotalMin;

      // Handle case where end time is next day
      if (diffMin < 0) {
        diffMin += 24 * 60;
      }

      const hours = parseFloat((diffMin / 60).toFixed(2));
      return hours > 0 ? hours : null;
    } catch (error) {
      return null;
    }
  };

  const handleFormSubmit = (formData: any) => {
    // Calculate hours from start_time and end_time
    if (formData.start_time && formData.end_time) {
      const hours = calculateHours(formData.start_time, formData.end_time);
      if (hours) {
        formData.hours = hours;
      }
    }

    if (formMode === 'create') {

      router.post(route('billing.time-entries.store'), formData, {
        onSuccess: (page) => {
          setIsFormModalOpen(false);
          if (page.props.flash.success) {
            toast.success(page.props.flash.success);
          }
          if (page.props.flash.error) {
            toast.error(page.props.flash.error);
          }
        },
        onError: (errors) => {
          // Check if it's an error from flash message
          const page = router.page as any;
          if (page?.props?.flash?.error) {
            toast.error(page.props.flash.error);
          } else {
            toast.error(`Failed to create time entry: ${Object.values(errors).join(', ')}`);
          }
        }
      });
    } else if (formMode === 'edit') {

      router.put(route('billing.time-entries.update', currentItem.id), formData, {
        onSuccess: (page) => {
          setIsFormModalOpen(false);
          if (page.props.flash.success) {
            toast.success(page.props.flash.success);
          }
          if (page.props.flash.error) {
            toast.error(page.props.flash.error);
          }
        },
        onError: (errors) => {
          // Check if it's an error from flash message
          const page = router.page as any;
          if (page?.props?.flash?.error) {
            toast.error(page.props.flash.error);
          } else {
            toast.error(`Failed to update time entry: ${Object.values(errors).join(', ')}`);
          }
        }
      });
    }
  };

  const handleDeleteConfirm = () => {

    router.delete(route('billing.time-entries.destroy', currentItem.id), {
      onSuccess: (page) => {
        setIsDeleteModalOpen(false);
        if (page.props.flash.success) {
          toast.success(page.props.flash.success);
        }
        if (page.props.flash.error) {
          toast.error(page.props.flash.error);
        }
      },
      onError: (errors) => {
        toast.error(`Failed to delete time entry: ${Object.values(errors).join(', ')}`);
      }
    });
  };

  const handleApprove = (timeEntry: any) => {

    router.put(route('billing.time-entries.approve', timeEntry.id), {}, {
      onSuccess: (page) => {
        if (page.props.flash.success) {
          toast.success(page.props.flash.success);
        }
        if (page.props.flash.error) {
          toast.error(page.props.flash.error);
        }
      },
      onError: (errors) => {
        toast.error(`Failed to approve time entry: ${Object.values(errors).join(', ')}`);
      }
    });
  };

  const handleSort = (field: string) => {
    const newDirection = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
    setSortField(field);
    setSortDirection(newDirection);

    router.get(route('billing.time-entries.index'), {
      page: 1,
      search: searchTerm || undefined,
      case_id: selectedCase !== 'all' ? selectedCase : undefined,
      user_id: selectedUser !== 'all' ? selectedUser : undefined,
      status: selectedStatus !== 'all' ? selectedStatus : undefined,
      is_billable: selectedBillable !== 'all' ? selectedBillable : undefined,
      date_from: dateFrom || undefined,
      date_to: dateTo || undefined,
      sort_field: field,
      sort_direction: newDirection,
      per_page: pageFilters.per_page
    }, { preserveState: true, preserveScroll: true });
  };

  const handleResetFilters = () => {
    setSearchTerm('');
    setSelectedCase('all');
    setSelectedUser('all');
    setSelectedStatus('all');
    setSelectedBillable('all');
    setDateFrom('');
    setDateTo('');
    setSortField('');
    setSortDirection('asc');
    setShowFilters(false);

    router.get(route('billing.time-entries.index'), {
      page: 1,
      per_page: pageFilters.per_page
    }, { preserveState: true, preserveScroll: true });
  };

  const breadcrumbs = [
    { title: t('Dashboard'), href: route('dashboard') },
    { title: t('Billing & Invoicing'), href: route('billing.time-entries.index') },
    { title: t('Time Entries') }
  ];

  // Define table columns
  const columns = [
    {
      key: 'entry_id',
      label: t('Entry ID'),
      sortable: true
    },
    {
      key: 'entry_date',
      label: t('Date'),
      sortable: true,
      render: (value: string) => `${window.appSettings?.formatDateTime(value, false) || '-'}`
    },
    {
      key: 'user',
      label: t('User'),
      render: (value: any) => value?.name || '-'
    },
    {
      key: 'case',
      label: t('Case'),
      render: (value: any) => value ? `${value.case_id} - ${value.title}` : t('General')
    },
    {
      key: 'hours',
      label: t('Hours'),
      render: (value: number) => `${value}h`
    },
    {
      key: 'is_billable',
      label: t('Billable'),
      render: (value: boolean) => (
        <span className={`inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ${value
            ? 'bg-green-50 text-green-700 ring-1 ring-inset ring-green-600/20'
            : 'bg-gray-50 text-gray-700 ring-1 ring-inset ring-gray-600/20'
          }`}>
          {value ? t('Yes') : t('No')}
        </span>
      )
    },
    {
      key: 'status',
      label: t('Status'),
      render: (value: string) => {
        const statusColors = {
          draft: 'bg-gray-50 text-gray-700 ring-gray-600/20',
          submitted: 'bg-blue-50 text-blue-700 ring-blue-600/20',
          approved: 'bg-green-50 text-green-700 ring-green-600/20',
          billed: 'bg-purple-50 text-purple-700 ring-purple-600/20'
        };

        return (
          <span className={`inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset ${statusColors[value as keyof typeof statusColors] || statusColors.draft}`}>
            {t(value?.charAt(0).toUpperCase() + value?.slice(1))}
          </span>
        );
      }
    },
    {
      key: 'total_amount',
      label: t('Amount'),
      render: (value: any, row: any) => {
        if (!row.is_billable || !row.billable_rate) return '-';
        return (formatCurrency(row.hours * row.billable_rate));
      }
    }
  ];

  // Define table actions
  const actions = [
    {
      label: t('View'),
      icon: 'Eye',
      action: 'view',
      className: 'text-blue-500',
      requiredPermission: 'view-time-entries'
    },
    {
      label: t('Edit'),
      icon: 'Edit',
      action: 'edit',
      className: 'text-amber-500',
      requiredPermission: 'edit-time-entries',
      condition: (row: any) => row.status !== 'billed'
    },
    {
      label: t('Approve'),
      icon: 'CheckCircle',
      action: 'approve',
      className: 'text-green-500',
      requiredPermission: 'approve-time-entries',
      condition: (row: any) => row.status === 'submitted'
    },

    {
      label: t('Delete'),
      icon: 'Trash2',
      action: 'delete',
      className: 'text-red-500',
      requiredPermission: 'delete-time-entries',
      condition: (row: any) => row.status !== 'billed'
    }
  ];

  // Check if user has manage-own-time-entries permission
  const hasManageOwnPermission = hasPermission(permissions, 'manage-own-time-entries') && !hasPermission(permissions, 'manage-any-time-entries');

  // Build user dependencies for dropdown
  const buildUserDependencies = () => {
    if (hasManageOwnPermission) {
      // Only show logged-in user
      const currentUser = users.find((u: any) => u.id === auth.user.id);
      return (cases || []).reduce((acc: any, caseItem: any) => {
        acc[caseItem.id.toString()] = currentUser ? [{
          value: currentUser.id.toString(),
          label: currentUser.name
        }] : [];
        return acc;
      }, {});
    } else {
      // Show all team members from case
      return (cases || []).reduce((acc: any, caseItem: any) => {
        const teamMembers = (caseItem.team_members || caseItem.teamMembers || []).map((tm: any) => ({
          value: tm.user.id.toString(),
          label: tm.user.name
        }));
        acc[caseItem.id.toString()] = teamMembers;
        return acc;
      }, {});
    }
  };

  // Handle time change to calculate hours
  const handleTimeChange = (startTime: string, endTime: string) => {
    const hours = calculateHours(startTime, endTime);
    setCalculatedHours(hours);
  };

  return (
    <PageTemplate
      title={t("Time Entries")}
      url="/billing/time-entries"
      actions={[

        ...(hasPermission(permissions, 'create-time-entries') ? [{
          label: t('Add Time Entry'),
          icon: <Plus className="h-4 w-4 mr-2" />,
          variant: 'default' as const,
          onClick: handleAddNew
        }] : [])
      ]}
      breadcrumbs={breadcrumbs}
      noPadding
    >
      {/* Search and filters section */}
      <div className="bg-white dark:bg-gray-900 rounded-lg shadow mb-4 p-4">
        <SearchAndFilterBar
          searchTerm={searchTerm}
          onSearchChange={setSearchTerm}
          onSearch={handleSearch}
          filters={[
            {
              name: 'case_id',
              label: t('Case'),
              type: 'select',
              searchable: true,
              value: selectedCase,
              onChange: setSelectedCase,
              options: [
                { value: 'all', label: t('All Cases') },
                ...(cases || []).map((caseItem: any) => ({
                  value: caseItem.id.toString(),
                  label: caseItem.case_id ? `${caseItem.case_id} - ${caseItem.title}` : 'General'
                }))
              ]
            },
            {
              name: 'user_id',
              label: t('User'),
              type: 'select',
              searchable: true,
              value: selectedUser,
              onChange: setSelectedUser,
              options: [
                { value: 'all', label: t('All Users') },
                ...(users || []).map((user: any) => ({
                  value: user.id.toString(),
                  label: user.name
                }))
              ]
            },
            {
              name: 'status',
              label: t('Status'),
              type: 'select',
              value: selectedStatus,
              onChange: setSelectedStatus,
              options: [
                { value: 'all', label: t('All Statuses') },
                { value: 'draft', label: t('Draft') },
                { value: 'submitted', label: t('Submitted') },
                { value: 'approved', label: t('Approved') },
                { value: 'billed', label: t('Billed') }
              ]
            },
            {
              name: 'is_billable',
              label: t('Billable'),
              type: 'select',
              value: selectedBillable,
              onChange: setSelectedBillable,
              options: [
                { value: 'all', label: t('All') },
                { value: '1', label: t('Billable') },
                { value: '0', label: t('Non-billable') }
              ]
            },
            {
              name: 'date_from',
              label: t('Date From'),
              type: 'date',
              value: dateFrom,
              onChange: setDateFrom
            },
            {
              name: 'date_to',
              label: t('Date To'),
              type: 'date',
              value: dateTo,
              onChange: setDateTo
            }
          ]}
          showFilters={showFilters}
          setShowFilters={setShowFilters}
          hasActiveFilters={hasActiveFilters}
          activeFilterCount={activeFilterCount}
          onResetFilters={handleResetFilters}
          onApplyFilters={applyFilters}
          currentPerPage={pageFilters.per_page?.toString() || "10"}
          onPerPageChange={(value) => {
            router.get(route('billing.time-entries.index'), {
              page: 1,
              per_page: parseInt(value),
              search: searchTerm || undefined,
              case_id: selectedCase !== 'all' ? selectedCase : undefined,
              user_id: selectedUser !== 'all' ? selectedUser : undefined,
              status: selectedStatus !== 'all' ? selectedStatus : undefined,
              is_billable: selectedBillable !== 'all' ? selectedBillable : undefined,
              date_from: dateFrom || undefined,
              date_to: dateTo || undefined,
              sort_field: sortField || undefined,
              sort_direction: sortDirection || undefined
            }, { preserveState: true, preserveScroll: true });
          }}
        />
      </div>

      {/* Content section */}
      <div className="bg-white dark:bg-gray-900 rounded-lg shadow overflow-hidden">
        <CrudTable
          columns={columns}
          actions={actions}
          data={timeEntries?.data || []}
          from={timeEntries?.from || 1}
          onAction={handleAction}
          sortField={sortField}
          sortDirection={sortDirection}
          onSort={handleSort}
          permissions={permissions}
          entityPermissions={{
            view: 'view-time-entries',
            create: 'create-time-entries',
            edit: 'edit-time-entries',
            delete: 'delete-time-entries'
          }}
        />

        {/* Pagination section */}
        <Pagination
          from={timeEntries?.from || 0}
          to={timeEntries?.to || 0}
          total={timeEntries?.total || 0}
          links={timeEntries?.links}
          entityName={t("time entries")}
          onPageChange={(url) => router.get(url)}
        />
      </div>

      {/* Form Modal (Create/Edit) */}
      <CrudFormModal
        isOpen={isFormModalOpen && formMode !== 'view'}
        onClose={() => setIsFormModalOpen(false)}
        onSubmit={handleFormSubmit}
        formConfig={{
          fields: [
            {
              name: 'case_user',
              type: 'dependent-dropdown',
              dependentConfig: [
                {
                  name: 'case_id',
                  label: t('Case'),
                  required: true,
                  searchable: true,
                  options: (cases || []).map((caseItem: any) => ({
                    value: caseItem.id.toString(),
                    label: caseItem.case_id ? `${caseItem.case_id} - ${caseItem.title}` : 'General'
                  }))
                },
                {
                  name: 'user_id',
                  label: t('Team Member'),
                  required: true,
                  searchable: true,
                  dependencies: buildUserDependencies()
                }
              ]
            },
            { name: 'description', label: t('Description'), type: 'textarea', required: true },
            { name: 'entry_date', label: t('Entry Date'), type: 'date', required: true },
            { name: 'start_time', label: t('Start Time'), type: 'time', required: true },
            { name: 'end_time', label: t('End Time'), type: 'time', required: true },
            { name: 'billable_rate', label: t('Hourly Rate'), type: 'currency', required: true, step: '0.01', min: '0' },
            {
              name: 'is_billable',
              label: t('Billable'),
              type: 'select',
              options: [
                { value: '1', label: t('Yes') },
                { value: '0', label: t('No') }
              ],
              defaultValue: '1'
            },
            {
              name: 'status',
              label: t('Status'),
              type: 'select',
              options: [
                { value: 'draft', label: t('Draft') },
                { value: 'submitted', label: t('Submitted') },
                { value: 'approved', label: t('Approved') }
              ],
              defaultValue: 'draft'
            },
            { name: 'notes', label: t('Notes'), type: 'textarea' }
          ],
          modalSize: 'xl',
          onFieldChange: (fieldName: string, value: string, formData: any) => {
            if (fieldName === 'start_time' || fieldName === 'end_time') {
              handleTimeChange(formData.start_time || '', formData.end_time || '');
            }
          }
        }}
        initialData={currentItem}
        title={
          formMode === 'create'
            ? t('Add New Time Entry')
            : t('Edit Time Entry')
        }
        mode={formMode}
      />

      {/* View Modal */}
      <CrudFormModal
        isOpen={isFormModalOpen && formMode === 'view'}
        onClose={() => setIsFormModalOpen(false)}
        onSubmit={() => { }}
        formConfig={{
          fields: [
            { name: 'entry_id', label: t('Entry ID'), type: 'text' },
            {
              name: 'case',
              label: t('Case'),
              type: 'text',
              render: () => {
                const caseData = currentItem?.case;
                return <div className="rounded-md border bg-gray-50 p-2">
                  {caseData ? `${caseData.case_id} - ${caseData.title}` : t('General (No Case)')}
                </div>;
              }
            },
            {
              name: 'user',
              label: t('User'),
              type: 'text',
              render: () => {
                return <div className="rounded-md border bg-gray-50 p-2">
                  {currentItem?.user?.name || '-'}
                </div>;
              }
            },
            { name: 'description', label: t('Description'), type: 'textarea' },
            { name: 'entry_date', label: t('Entry Date'), type: 'date' },
            { name: 'start_time', label: t('Start Time'), type: 'time' },
            { name: 'end_time', label: t('End Time'), type: 'time' },
            { name: 'hours', label: t('Hours'), type: 'text' },
            { name: 'billable_rate', label: t('Hourly Rate'), type: 'text' },
            {
              name: 'is_billable',
              label: t('Billable'),
              type: 'text',
              render: () => {
                const value = currentItem?.is_billable;
                return <div className="rounded-md border bg-gray-50 p-2">
                  {(value === 1 || value === '1' || value === true) ? t('Yes') : t('No')}
                </div>;
              }
            },
            {
              name: 'status',
              label: t('Status'),
              type: 'text',
              render: () => {
                const status = currentItem?.status;
                return <div className="rounded-md border bg-gray-50 p-2">
                  {t(status?.charAt(0).toUpperCase() + status?.slice(1))}
                </div>;
              }
            },
            { name: 'notes', label: t('Notes'), type: 'textarea' }
          ],
          modalSize: 'xl'
        }}
        initialData={currentItem}
        title={t('View Time Entry')}
        mode="view"
      />



      {/* Delete Modal */}
      <CrudDeleteModal
        isOpen={isDeleteModalOpen}
        onClose={() => setIsDeleteModalOpen(false)}
        onConfirm={handleDeleteConfirm}
        itemName={currentItem?.entry_id || ''}
        entityName="time entry"
      />
    </PageTemplate>
  );
}
