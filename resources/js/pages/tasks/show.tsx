import { PageTemplate } from '@/components/page-template';
import { usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowLeft, MessageSquare } from 'lucide-react';
import { getImagePath } from '@/utils/helpers';

export default function TaskShow() {
    const { t } = useTranslation();
    const { task, comments } = usePage().props as any;

    const breadcrumbs = [
        { title: t('Dashboard'), href: route('dashboard') },
        { title: t('Task & Workflow'), href: route('tasks.index') },
        { title: t('Tasks'), href: route('tasks.index') },
        { title: t('Task Details') }
    ];

    const pageActions = [
        {
            label: t('Back'),
            icon: <ArrowLeft className="h-4 w-4 mr-2" />,
            variant: 'outline',
            onClick: () => router.get(route('tasks.index'))
        }
    ];

    const getPriorityColor = (priority: string) => {
        const colors = {
            critical: 'bg-red-100 text-red-800 ring-1 ring-inset ring-red-600/20',
            high: 'bg-orange-100 text-orange-800 ring-1 ring-inset ring-orange-600/20',
            medium: 'bg-yellow-100 text-yellow-800 ring-1 ring-inset ring-yellow-600/20',
            low: 'bg-emerald-100 text-emerald-800 ring-1 ring-inset ring-emerald-600/20'
        };
        return colors[priority as keyof typeof colors] || 'bg-gray-100 text-gray-800 ring-1 ring-inset ring-gray-600/20';
    };

    const getStatusColor = (status: string) => {
        const colors = {
            not_started: 'bg-gray-100 text-gray-800 ring-1 ring-inset ring-gray-600/20',
            in_progress: 'bg-blue-100 text-blue-800 ring-1 ring-inset ring-blue-600/20',
            completed: 'bg-emerald-100 text-emerald-800 ring-1 ring-inset ring-emerald-600/20',
            on_hold: 'bg-red-100 text-red-800 ring-1 ring-inset ring-red-600/20'
        };
        return colors[status as keyof typeof colors] || 'bg-gray-100 text-gray-800 ring-1 ring-inset ring-gray-600/20';
    };

    return (
        <PageTemplate
            title={task?.title || t("Task Details")}
            url={`/tasks/${task?.id}`}
            actions={pageActions}
            breadcrumbs={breadcrumbs}
            noPadding
        >
            <div className="bg-white dark:bg-gray-900 rounded-lg shadow overflow-hidden">
                <div className="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
                    <div className="flex items-center justify-between">
                        <div>
                            <h3 className="text-lg font-bold text-gray-900 dark:text-white">
                                {task?.task_id}
                            </h3>
                            <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                {t('Task Details')}
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            <span className={`inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ${getPriorityColor(task?.priority)}`}>
                                {t(task?.priority?.charAt(0).toUpperCase() + task?.priority?.slice(1))}
                            </span>
                            <span className={`inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ${getStatusColor(task?.status)}`}>
                                {t(task?.status?.replace('_', ' ').replace(/\b\w/g, (l: string) => l.toUpperCase()))}
                            </span>
                        </div>
                    </div>
                </div>

                <div className="px-6 py-4">
                    <dl className="grid grid-cols-1 gap-x-4 gap-y-6 sm:grid-cols-2">
                        <div>
                            <dt className="text-sm font-medium text-gray-500 dark:text-gray-400">{t('Title')}</dt>
                            <dd className="mt-1 text-sm text-gray-900 dark:text-white">{task?.title}</dd>
                        </div>

                        <div>
                            <dt className="text-sm font-medium text-gray-500 dark:text-gray-400">{t('Task Type')}</dt>
                            <dd className="mt-1 text-sm text-gray-900 dark:text-white">{task?.task_type?.name || '-'}</dd>
                        </div>

                        <div>
                            <dt className="text-sm font-medium text-gray-500 dark:text-gray-400">{t('Assigned To')}</dt>
                            <dd className="mt-1 text-sm text-gray-900 dark:text-white">{task?.assigned_user?.name || '-'}</dd>
                        </div>

                        <div>
                            <dt className="text-sm font-medium text-gray-500 dark:text-gray-400">{t('Case')}</dt>
                            <dd className="mt-1 text-sm text-gray-900 dark:text-white">
                                {task?.case ? `${task.case.case_id} - ${task.case.title}` : '-'}
                            </dd>
                        </div>

                        <div>
                            <dt className="text-sm font-medium text-gray-500 dark:text-gray-400">{t('Due Date')}</dt>
                            <dd className="mt-1 text-sm text-gray-900 dark:text-white">
                                {task?.due_date ? window.appSettings?.formatDateTime(task.due_date, false) : '-'}
                            </dd>
                        </div>

                        <div>
                            <dt className="text-sm font-medium text-gray-500 dark:text-gray-400">{t('Estimated Duration')}</dt>
                            <dd className="mt-1 text-sm text-gray-900 dark:text-white">
                                {task?.estimated_duration ? `${task.estimated_duration} ${t('minutes')}` : '-'}
                            </dd>
                        </div>

                        <div>
                            <dt className="text-sm font-medium text-gray-500 dark:text-gray-400">{t('Created By')}</dt>
                            <dd className="mt-1 text-sm text-gray-900 dark:text-white">{task?.creator?.name || '-'}</dd>
                        </div>

                        <div>
                            <dt className="text-sm font-medium text-gray-500 dark:text-gray-400">{t('Date')}</dt>
                            <dd className="mt-1 text-sm text-gray-900 dark:text-white">
                                {task?.created_at ? window.appSettings?.formatDateTime(task.created_at, false) : '-'}
                            </dd>
                        </div>

                        {task?.description && (
                            <div className="sm:col-span-2">
                                <dt className="text-sm font-medium text-gray-500 dark:text-gray-400">{t('Description')}</dt>
                                <dd className="mt-1 text-sm text-gray-900 dark:text-white whitespace-pre-wrap">{task.description}</dd>
                            </div>
                        )}

                        {task?.notes && (
                            <div className="sm:col-span-2">
                                <dt className="text-sm font-medium text-gray-500 dark:text-gray-400">{t('Notes')}</dt>
                                <dd className="mt-1 text-sm text-gray-900 dark:text-white whitespace-pre-wrap">{task.notes}</dd>
                            </div>
                        )}
                    </dl>
                </div>
            </div>
            {/* Task Comments */}
            {comments && comments.length > 0 && (
                <div className="mt-6 rounded-lg border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900">
                    <div className="p-6">
                        <div className="flex items-center gap-3 mb-4">
                            <div className="bg-gray-100 dark:bg-gray-800 rounded-lg p-2">
                                <MessageSquare className="h-5 w-5 text-gray-600 dark:text-gray-400" />
                            </div>
                            <div>
                                <h2 className="text-lg font-semibold text-gray-900 dark:text-white">{t('Recent Comments')}</h2>
                                <p className="text-sm text-gray-600 dark:text-gray-400">{comments.length} {t('recent comments')}</p>
                            </div>
                        </div>

                        <div className="space-y-4">
                            {comments.map((comment: any) => (
                                <div key={comment.id} className="border-l-4 border-gray-200 dark:border-gray-700 pl-4">
                                    <div className="flex items-start justify-between">
                                        <div className="flex items-center gap-3 mb-2">
                                            <div className="h-6 w-6 rounded-full bg-gray-300 dark:bg-gray-600 flex items-center justify-center">
                                                <div className="flex items-center gap-3">
                                                    <img
                                                        src={comment.creator?.avatar}
                                                        alt={comment.creator?.name}
                                                        className="rounded-full object-cover"
                                                        onError={(e) => {
                                                            const target = e.target as HTMLImageElement;
                                                            target.src = getImagePath('/storage/media/avatars/avatar.png');
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                            <div>
                                                <p className="text-sm font-medium text-gray-900 dark:text-white">{comment.creator?.name}</p>
                                                <p className="text-xs text-gray-500 dark:text-gray-400">{window.appSettings?.formatDateTime(comment.created_at, false) || '-'}</p>
                                            </div>
                                        </div>
                                    </div>
                                    <p className="text-sm text-gray-700 dark:text-gray-300 ml-9">{comment.comment_text}</p>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </PageTemplate>
    );
}
