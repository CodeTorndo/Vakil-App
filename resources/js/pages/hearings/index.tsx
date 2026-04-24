import { useState } from 'react';
import { PageTemplate } from '@/components/page-template';
import { usePage, router } from '@inertiajs/react';
import { Plus, Calendar, Clock } from 'lucide-react';
import { hasPermission } from '@/utils/authorization';
import { CrudTable } from '@/components/CrudTable';
import { CrudFormModal } from '@/components/CrudFormModal';
import { CrudDeleteModal } from '@/components/CrudDeleteModal';
import { toast } from '@/components/custom-toast';
import { useTranslation } from 'react-i18next';
import { Pagination } from '@/components/ui/pagination';
import { SearchAndFilterBar } from '@/components/ui/search-and-filter-bar';
import { capitalize } from '@/utils/helpers';

export default function Hearings() {
  const { t } = useTranslation();
  const { auth, hearings, cases, courts, judges, hearingTypes, googleCalendarEnabled, filters: pageFilters = {} } = usePage().props as any;
  const permissions = auth?.permissions || [];

  const [searchTerm, setSearchTerm] = useState(pageFilters.search || '');
  const [selectedStatus, setSelectedStatus] = useState(pageFilters.status || 'all');
  const [selectedCourt, setSelectedCourt] = useState(pageFilters.court_id || 'all');
  const [showFilters, setShowFilters] = useState(false);
  const [isFormModalOpen, setIsFormModalOpen] = useState(false);
  const [isDeleteModalOpen, setIsDeleteModalOpen] = useState(false);
  const [isViewModalOpen, setIsViewModalOpen] = useState(false);
  const [currentItem, setCurrentItem] = useState<any>(null);
  const [formMode, setFormMode] = useState<'create' | 'edit' | 'view'>('create');

  const handleSearch = (e: React.FormEvent) => {
    e.preventDefault();
    applyFilters();
  };

  const applyFilters = () => {
    router.get(route('hearings.index'), {
      page: 1,
      search: searchTerm || undefined,
      status: selectedStatus !== 'all' ? selectedStatus : undefined,
      court_id: selectedCourt !== 'all' ? selectedCourt : undefined,
      per_page: pageFilters.per_page
    }, { preserveState: true, preserveScroll: true });
  };

  const handleSort = (field: string) => {
    const direction = pageFilters.sort_field === field && pageFilters.sort_direction === 'asc' ? 'desc' : 'asc';
    router.get(route('hearings.index'), {
      sort_field: field,
      sort_direction: direction,
      page: 1,
      search: searchTerm || undefined,
      status: selectedStatus !== 'all' ? selectedStatus : undefined,
      court_id: selectedCourt !== 'all' ? selectedCourt : undefined,
      per_page: pageFilters.per_page
    }, { preserveState: true, preserveScroll: true });
  };

  const handleAction = (action: string, item: any) => {
    setCurrentItem(item);
    switch (action) {
      case 'view':
        setIsViewModalOpen(true);
        break;
      case 'edit':
        setFormMode('edit');
        setIsFormModalOpen(true);
        break;
      case 'delete':
        setIsDeleteModalOpen(true);
        break;
    }
  };

  const handleAddNew = () => {
    setCurrentItem(null);
    setFormMode('create');
    setIsFormModalOpen(true);
  };

  const handleFormSubmit = (formData: any) => {
    if (formMode === 'create') {
      router.post(route('hearings.store'), formData, {
        onSuccess: (page) => {
          setIsFormModalOpen(false);
          if (page.props.flash.success) {
            toast.success(page.props.flash.success);
          }
        },
        onError: (errors) => {
          const errorMessages = Object.values(errors).flat().join(', ');
          toast.error(`Failed to schedule hearing: ${errorMessages}`);
        }
      });
    } else if (formMode === 'edit') {
      router.put(route('hearings.update', currentItem.id), formData, {
        onSuccess: (page) => {
          setIsFormModalOpen(false);
          if (page.props.flash.success) {
            toast.success(page.props.flash.success);
          }
        },
        onError: (errors) => {
          const errorMessages = Object.values(errors).flat().join(', ');
          toast.error(`Failed to update hearing: ${errorMessages}`);
        }
      });
    }
  };

  const handleDeleteConfirm = () => {
    router.delete(route('hearings.destroy', currentItem.id), {
      onSuccess: (page) => {
        setIsDeleteModalOpen(false);
        if (page.props.flash.success) {
          toast.success(page.props.flash.success);
        }
      },
      onError: (errors) => {
        toast.error('Failed to delete hearing');
      }
    });
  };

  const handleResetFilters = () => {
    setSearchTerm('');
    setSelectedStatus('all');
    setSelectedCourt('all');
    setShowFilters(false);
    router.get(route('hearings.index'), {
      page: 1,
      per_page: pageFilters.per_page
    }, { preserveState: true, preserveScroll: true });
  };

  const pageActions = [];
  if (hasPermission(permissions, 'create-hearings')) {
    pageActions.push({
      label: t('Schedule Hearing'),
      icon: <Plus className="h-4 w-4 mr-2" />,
      variant: 'default',
      onClick: () => handleAddNew()
    });
  }

  const breadcrumbs = [
    { title: t('Dashboard'), href: route('dashboard') },
    { title: t('Case Management'), href: route('cases.index') },
    { title: t('Hearings') }
  ];

  const columns = [
    { key: 'hearing_id', label: t('Hearing ID'), sortable: true },
    { key: 'title', label: t('Title'), sortable: true },
    {
      key: 'case',
      label: t('Case'),
      render: (value: any) => value ? `${value.case_id} - ${value.title}` : '-'
    },
    {
      key: 'court',
      label: t('Court'),
      render: (value: any) => value?.name || '-'
    },
    {
      key: 'judge',
      label: t('Judge'),
      render: (value: any) => value?.name || '-'
    },
    {
      key: 'hearing_date',
      label: t('Date & Time'),
      sortable: true,
      render: (value: string, row: any) => (
        <div className="flex flex-col">
          <div className="flex items-center gap-1">
            <Calendar className="h-3 w-3" />
            <span>{window.appSettings?.formatDate(value) || new Date(value).toLocaleDateString()}</span>
          </div>
          <div className="flex items-center gap-1 text-xs text-gray-500">
            <Clock className="h-3 w-3" />
            <span>{window.appSettings?.formatTime(`2000-01-01T${row.hearing_time}`) || row.hearing_time} ({row.duration_minutes}min)</span>
          </div>
        </div>
      )
    },
    {
      key: 'status',
      label: t('Status'),
      render: (value: string) => {
        const statusColors = {
          scheduled: 'bg-blue-50 text-blue-700 ring-blue-600/20',
          in_progress: 'bg-yellow-50 text-yellow-700 ring-yellow-600/20',
          completed: 'bg-green-50 text-green-700 ring-green-600/20',
          postponed: 'bg-orange-50 text-orange-700 ring-orange-600/20',
          cancelled: 'bg-red-50 text-red-700 ring-red-600/20'
        };
        return (
          <span className={`inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset ${statusColors[value as keyof typeof statusColors] || 'bg-gray-50 text-gray-700 ring-gray-600/20'}`}>
            {capitalize(value)}
          </span>
        );
      }
    }
  ];

  const actions = [
    { label: t('View'), icon: 'Eye', action: 'view', className: 'text-blue-500', requiredPermission: 'view-hearings' },
    { label: t('Edit'), icon: 'Edit', action: 'edit', className: 'text-amber-500', requiredPermission: 'edit-hearings' },
    { label: t('Delete'), icon: 'Trash2', action: 'delete', className: 'text-red-500', requiredPermission: 'delete-hearings' }
  ];

  const statusOptions = [
    { value: 'all', label: t('All Statuses') },
    { value: 'scheduled', label: t('Scheduled') },
    { value: 'in_progress', label: t('In Progress') },
    { value: 'completed', label: t('Completed') },
    { value: 'postponed', label: t('Postponed') },
    { value: 'cancelled', label: t('Cancelled') }
  ];

  const courtOptions = [
    { value: 'all', label: t('All Courts') },
    ...(courts || []).map((court: any) => ({
      value: court.id.toString(),
      label: court.name
    }))
  ];

  return (
    <PageTemplate title={t("Hearings")} url="/hearings" actions={pageActions} breadcrumbs={breadcrumbs} noPadding>
      <div className="bg-white dark:bg-gray-900 rounded-lg shadow mb-4 p-4">
        <SearchAndFilterBar
          searchTerm={searchTerm}
          onSearchChange={setSearchTerm}
          onSearch={handleSearch}
          filters={[
            { name: 'status', label: t('Status'), type: 'select', value: selectedStatus, onChange: setSelectedStatus, options: statusOptions },
            { name: 'court_id', label: t('Court'), type: 'select', value: selectedCourt, onChange: setSelectedCourt, options: courtOptions }
          ]}
          showFilters={showFilters}
          setShowFilters={setShowFilters}
          hasActiveFilters={() => searchTerm !== '' || selectedStatus !== 'all' || selectedCourt !== 'all'}
          activeFilterCount={() => (searchTerm ? 1 : 0) + (selectedStatus !== 'all' ? 1 : 0) + (selectedCourt !== 'all' ? 1 : 0)}
          onResetFilters={handleResetFilters}
          onApplyFilters={applyFilters}
          currentPerPage={pageFilters.per_page?.toString() || "10"}
          onPerPageChange={(value) => {
            router.get(route('hearings.index'), {
              page: 1,
              per_page: parseInt(value),
              search: searchTerm || undefined,
              status: selectedStatus !== 'all' ? selectedStatus : undefined,
              court_id: selectedCourt !== 'all' ? selectedCourt : undefined
            }, { preserveState: true, preserveScroll: true });
          }}
        />
      </div>

      <div className="bg-white dark:bg-gray-900 rounded-lg shadow overflow-hidden">
        <CrudTable
          columns={columns}
          actions={actions}
          data={hearings?.data || []}
          from={hearings?.from || 1}
          onAction={handleAction}
          sortField={pageFilters.sort_field}
          sortDirection={pageFilters.sort_direction}
          onSort={handleSort}
          permissions={permissions}
          entityPermissions={{
            view: 'view-hearings',
            create: 'create-hearings',
            edit: 'edit-hearings',
            delete: 'delete-hearings'
          }}
        />

        <Pagination
          from={hearings?.from || 0}
          to={hearings?.to || 0}
          total={hearings?.total || 0}
          links={hearings?.links}
          entityName={t("hearings")}
          onPageChange={(url) => router.get(url)}
        />
      </div>

      <CrudFormModal
        isOpen={isFormModalOpen}
        onClose={() => setIsFormModalOpen(false)}
        onSubmit={handleFormSubmit}
        formConfig={{
          fields: [
            {
              name: 'case_id',
              label: t('Case'),
              type: 'select',
              searchable: true,
              required: true,
              options: cases ? cases.map((c: any) => ({ value: c.id.toString(), label: `${c.case_id} - ${c.title}` })) : []
            },
            {
              name: 'court_judge',
              type: 'dependent-dropdown',
              dependentConfig: [
                {
                  name: 'court_id',
                  label: t('Court'),
                  required: true,
                  searchable: true,
                  options: courts ? courts.map((c: any) => ({ value: c.id.toString(), label: c.name })) : []
                },
                {
                  name: 'judge_id',
                  label: t('Judge'),
                  required: true,
                  searchable: true,
                  apiEndpoint: '/api/hearings/court-judges/{court_id}'
                }
              ]
            },
            {
              name: 'hearing_type_id',
              label: t('Hearing Type'),
              type: 'select',
              searchable: true,
              required: true,
              placeholder: t('Select Hearing Type'),
              options: hearingTypes ? hearingTypes.map((ht: any) => ({ value: ht.id.toString(), label: ht.name, duration: ht.duration_estimate })) : [],
              onChange: (value: string, formData: any, setFormData: any) => {
                const selectedType = hearingTypes?.find((ht: any) => ht.id.toString() === value);
                if (selectedType && selectedType.duration_estimate && !formData.duration_minutes) {
                  setFormData((prev: any) => ({ ...prev, duration_minutes: selectedType.duration_estimate }));
                }
              }
            },
            { name: 'title', label: t('Title'), type: 'text', required: true },
            { name: 'description', label: t('Description'), type: 'textarea' },
            { name: 'hearing_date', label: t('Date'), type: 'date', required: true },
            { name: 'hearing_time', label: t('Time'), type: 'time', required: true },
            { name: 'duration_minutes', label: t('Duration (minutes)'), type: 'number' },
            {
              name: 'status',
              label: t('Status'),
              type: 'select',
              options: statusOptions.filter(opt => opt.value !== 'all'),
              defaultValue: 'scheduled'
            },
            { name: 'notes', label: t('Notes'), type: 'textarea' },
            ...(formMode === 'edit' ? [{ name: 'outcome', label: t('Outcome'), type: 'textarea' }] : [])
          ].concat(googleCalendarEnabled && formMode === 'create' ? [{
            name: 'sync_with_google_calendar',
            label: t('Synchronize in Google Calendar'),
            type: 'switch',
            defaultValue: false
          }] : []),
          modalSize: 'xl'
        }}
        initialData={currentItem ? {
          ...currentItem,
          court_id: currentItem.court_id?.toString() || currentItem.court?.id?.toString(),
          judge_id: currentItem.judge_id?.toString() || currentItem.judge?.id?.toString(),
          case_id: currentItem.case_id?.toString() || currentItem.case?.id?.toString(),
          hearing_type_id: currentItem.hearing_type_id?.toString() || currentItem.hearing_type?.id?.toString()
        } : null}
        title={
          formMode === 'create'
            ? t('Schedule New Hearing')
            : t('Edit Hearing')
        }
        mode={formMode}
      />

      <CrudFormModal
        isOpen={isViewModalOpen}
        onClose={() => setIsViewModalOpen(false)}
        onSubmit={() => { }}
        formConfig={{
          fields: [
            { name: 'hearing_id', label: t('Hearing ID'), type: 'text', readOnly: true },
            { name: 'title', label: t('Title'), type: 'text', readOnly: true },
            { name: 'case', label: t('Case'), type: 'text', readOnly: true },
            { name: 'court', label: t('Court'), type: 'text', readOnly: true },
            { name: 'judge', label: t('Judge'), type: 'text', readOnly: true },
            { name: 'hearing_type', label: t('Type'), type: 'text', readOnly: true },
            { name: 'description', label: t('Description'), type: 'textarea', readOnly: true },
            { name: 'hearing_date', label: t('Date'), type: 'text', readOnly: true },
            { name: 'hearing_time', label: t('Time'), type: 'time', readOnly: true },
            { name: 'duration_minutes', label: t('Duration (minutes)'), type: 'text', readOnly: true },
            { name: 'status', label: t('Status'), type: 'text', readOnly: true },
            { name: 'notes', label: t('Notes'), type: 'textarea', readOnly: true }
          ],
          modalSize: 'xl'
        }}
        initialData={{
          ...currentItem,
          case: currentItem?.case ? `${currentItem.case.case_id} - ${currentItem.case.title}` : '-',
          court: currentItem?.court?.name || '-',
          judge: currentItem?.judge?.name || '-',
          hearing_type: currentItem?.hearing_type?.name || '-',
          hearing_date: currentItem?.hearing_date ? (window.appSettings?.formatDate(currentItem.hearing_date) || new Date(currentItem.hearing_date).toLocaleDateString()) : '-',
          hearing_time: currentItem?.hearing_time || '-',
          duration_minutes: currentItem?.duration_minutes ? `${currentItem.duration_minutes} minutes` : '-',
          status: currentItem?.status ? capitalize(currentItem.status) : '-'
        }}
        title={t('View Hearing Details')}
        mode='view'
      />

      <CrudDeleteModal
        isOpen={isDeleteModalOpen}
        onClose={() => setIsDeleteModalOpen(false)}
        onConfirm={handleDeleteConfirm}
        itemName={currentItem?.title || ''}
        entityName="hearing"
      />
    </PageTemplate>
  );
}
