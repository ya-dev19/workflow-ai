import { Icon } from './Icon';
import type { DashboardLoadState, DashboardTask } from '../types/dashboard';

interface RecentTasksProps {
  tasks: DashboardTask[];
  loadState: DashboardLoadState;
}

const statusLabels: Record<DashboardTask['status'], string> = {
  pending: '未着手',
  in_progress: '進行中',
  completed: '完了',
};

const statusStyles: Record<DashboardTask['status'], string> = {
  pending: 'pending',
  in_progress: 'in-progress',
  completed: 'completed',
};

const priorityLabels: Record<DashboardTask['priority'], string> = {
  low: '低',
  medium: '中',
  high: '高',
};

function formatDueDate(date: string | null): string {
  if (!date) return '期限未設定';
  return new Date(`${date}T00:00:00`).toLocaleDateString('ja-JP');
}

function taskStateMessage(loadState: DashboardLoadState): string {
  if (loadState === 'loading') return 'タスクを読み込み中です…';
  if (loadState === 'error') return 'タスクを読み込めませんでした。';
  return 'タスクはありません。';
}

export function RecentTasks({ tasks, loadState }: RecentTasksProps) {
  return (
    <section className="panel tasks-panel">
      <div className="panel-heading"><div><h2>最近のタスク</h2><p>進行中の業務を確認できます</p></div><a className="text-link" href="#tasks">すべて見る <Icon name="arrow" size={15} /></a></div>
      <div className="task-table-wrap">
        <table className="task-table">
          <thead><tr><th>タスク</th><th>期限</th><th>ステータス</th><th>優先度</th><th><span className="sr-only">その他</span></th></tr></thead>
          <tbody>
            {tasks.length === 0 ? (
              <tr><td className="table-state" colSpan={5}>{taskStateMessage(loadState)}</td></tr>
            ) : tasks.map((task) => (
              <tr key={`${task.title}-${task.due_date ?? ''}`}>
                <td><div className="task-name">{task.title}<small>{task.description || '説明なし'}</small></div></td>
                <td className="due-date">{formatDueDate(task.due_date)}</td>
                <td><span className={`status-pill status-${statusStyles[task.status]}`}><i />{statusLabels[task.status]}</span></td>
                <td><span className={`priority priority-${task.priority}`}><i />{priorityLabels[task.priority]}</span></td>
                <td><button className="row-more" type="button" aria-label={`${task.title}のその他の操作`}><Icon name="more" size={18} /></button></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  );
}
