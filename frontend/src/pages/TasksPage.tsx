import { useEffect, useState } from 'react';
import { Icon } from '../components/Icon';
import { TaskForm } from '../components/TaskForm';
import type { Task, TaskFilters, TaskInput, TaskPriority, TaskStatus } from '../types/task';

type PageLoadState = 'loading' | 'error' | 'success';

interface TasksPageProps {
  tasks: Task[];
  loadState: PageLoadState;
  loadError: string | null;
  onCreateTask: (input: TaskInput) => void;
  onUpdateTask: (taskId: number, input: TaskInput) => void;
  onUpdateTaskStatus: (taskId: number, status: TaskStatus) => void;
  onDeleteTask: (taskId: number) => void;
  createRequest: number;
  onCreateRequestHandled: () => void;
}

const statusLabels: Record<TaskStatus, string> = {
  pending: '未着手',
  in_progress: '進行中',
  completed: '完了',
};

const priorityLabels: Record<TaskPriority, string> = {
  low: '低',
  medium: '中',
  high: '高',
};

function formatDueDate(date: string | null): string {
  return date ? new Date(`${date}T00:00:00`).toLocaleDateString('ja-JP') : '期限未設定';
}

export function TasksPage({ tasks, loadState, loadError, onCreateTask, onUpdateTask, onUpdateTaskStatus, onDeleteTask, createRequest, onCreateRequestHandled }: TasksPageProps) {
  const [statusFilter, setStatusFilter] = useState<TaskFilters['status']>('');
  const [priorityFilter, setPriorityFilter] = useState<TaskFilters['priority']>('');
  const [formTask, setFormTask] = useState<Task | null>(null);
  const [formOpen, setFormOpen] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [deletingTask, setDeletingTask] = useState<Task | null>(null);
  const [deleting, setDeleting] = useState(false);

  useEffect(() => {
    if (createRequest > 0) {
      openCreateForm();
      onCreateRequestHandled();
    }
  }, [createRequest]);

  function openCreateForm() {
    setFormTask(null);
    setFormError(null);
    setFormOpen(true);
  }

  function openEditForm(taskId: number) {
    setFormError(null);
    setFormTask(tasks.find((task) => task.id === taskId) ?? null);
    setFormOpen(true);
  }

  function handleSubmit(input: TaskInput) {
    setSaving(true);
    setFormError(null);
    if (formTask) onUpdateTask(formTask.id, input);
    else onCreateTask(input);
    setFormOpen(false);
    setFormTask(null);
    setSaving(false);
  }

  function handleStatusChange(task: Task, status: TaskStatus) {
    onUpdateTaskStatus(task.id, status);
  }

  function handleDelete() {
    if (!deletingTask) return;
    setDeleting(true);
    onDeleteTask(deletingTask.id);
    setDeletingTask(null);
    setDeleting(false);
  }

  function closeForm() {
    if (saving) return;
    setFormOpen(false);
    setFormTask(null);
    setFormError(null);
  }

  const visibleTasks = tasks.filter((task) => (!statusFilter || task.status === statusFilter) && (!priorityFilter || task.priority === priorityFilter));

  return (
    <main className="dashboard-main tasks-page">
      <section className="welcome-row tasks-welcome">
        <div><span className="section-kicker">業務を整理して、次の一歩へ</span><h1>タスク管理</h1><p>タスクの進捗、優先度、期限をまとめて管理できます。</p></div>
        <button className="primary-button" type="button" onClick={openCreateForm} disabled={loadState !== 'success'}><span className="button-plus">＋</span> 新しいタスク</button>
      </section>

      {loadError && <p className="dashboard-error" role="alert">{loadError}</p>}

      <section className="panel task-management-panel" aria-labelledby="task-list-heading">
        <div className="panel-heading task-management-heading">
          <div><h2 id="task-list-heading">タスク一覧</h2><p>{loadState === 'success' ? `${visibleTasks.length}件のタスク` : 'タスクを確認できます'}</p></div>
          <div className="task-filters">
            <label><span className="sr-only">状態で絞り込み</span><select value={statusFilter} onChange={(event) => setStatusFilter(event.target.value as TaskFilters['status'])}>
              <option value="">すべての状態</option><option value="pending">未着手</option><option value="in_progress">進行中</option><option value="completed">完了</option>
            </select></label>
            <label><span className="sr-only">優先度で絞り込み</span><select value={priorityFilter} onChange={(event) => setPriorityFilter(event.target.value as TaskFilters['priority'])}>
              <option value="">すべての優先度</option><option value="high">高</option><option value="medium">中</option><option value="low">低</option>
            </select></label>
          </div>
        </div>

        {loadState === 'loading' ? <div className="task-page-state" role="status">タスクを読み込み中です…</div> : loadState === 'error' && tasks.length === 0 ? (
          <div className="task-page-state task-page-error" role="alert">タスクを表示できませんでした。接続を確認してください。</div>
        ) : visibleTasks.length === 0 ? (
          <div className="task-empty-state"><span className="empty-task-icon"><Icon name="tasks" size={22} /></span><strong>タスクはまだありません</strong><p>最初のタスクを登録して、業務の進捗を管理しましょう。</p><button className="secondary-button" type="button" onClick={openCreateForm}>タスクを登録する</button></div>
        ) : (
          <div className="task-table-wrap">
            <table className="task-table task-management-table">
              <thead><tr><th>タスク</th><th>期限</th><th>ステータス</th><th>優先度</th><th className="task-actions-heading">操作</th></tr></thead>
              <tbody>{visibleTasks.map((task) => (
                <tr key={task.id}>
                  <td><div className="task-name">{task.title}<small>{task.description || '説明なし'}</small></div></td>
                  <td className="due-date">{formatDueDate(task.due_date)}</td>
                  <td>
                    <label className="status-select-wrap"><span className="sr-only">{task.title}のステータス</span><select className={`status-select status-${task.status.replace('_', '-')}`} value={task.status} onChange={(event) => handleStatusChange(task, event.target.value as TaskStatus)}>
                      {Object.entries(statusLabels).map(([value, label]) => <option value={value} key={value}>{label}</option>)}
                    </select></label>
                  </td>
                  <td><span className={`priority priority-${task.priority}`}><i />{priorityLabels[task.priority]}</span></td>
                  <td><div className="task-row-actions"><button type="button" className="task-action-button" onClick={() => openEditForm(task.id)} aria-label={`${task.title}を編集`}>編集</button><button type="button" className="task-action-button task-delete-action" onClick={() => setDeletingTask(task)} aria-label={`${task.title}を削除`}>削除</button></div></td>
                </tr>
              ))}</tbody>
            </table>
          </div>
        )}
      </section>

      <footer className="dashboard-footer"><span>WorkFlow AI</span><span>大切な仕事に、ゆとりを。</span><span>タスク管理</span></footer>

      {formOpen && <div className="task-modal-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) closeForm(); }}>
        <section className="task-modal" role="dialog" aria-modal="true" aria-labelledby="task-form-title">
          <header className="task-modal-header"><div><span className="section-kicker">タスク管理</span><h2 id="task-form-title">{formTask ? 'タスクを編集' : '新しいタスク'}</h2></div><button className="task-modal-close" type="button" onClick={closeForm} aria-label="閉じる" disabled={saving}>×</button></header>
          <TaskForm key={formTask?.id ?? 'new'} task={formTask} submitting={saving} error={formError} onCancel={closeForm} onSubmit={handleSubmit} />
        </section>
      </div>}

      {deletingTask && <div className="task-modal-backdrop" role="presentation">
        <section className="task-confirm-dialog" role="alertdialog" aria-modal="true" aria-labelledby="delete-task-title" aria-describedby="delete-task-description">
          <span className="delete-warning-icon"><Icon name="alert" size={21} /></span><h2 id="delete-task-title">タスクを削除しますか？</h2><p id="delete-task-description">「{deletingTask.title}」をこのデモ画面から削除します。ページを再読み込みすると初期サンプルデータに戻ります。</p>
          <div className="task-form-actions"><button className="secondary-button" type="button" onClick={() => setDeletingTask(null)} disabled={deleting}>キャンセル</button><button className="danger-button" type="button" onClick={handleDelete} disabled={deleting}>{deleting ? '削除中…' : '削除する'}</button></div>
        </section>
      </div>}
    </main>
  );
}
