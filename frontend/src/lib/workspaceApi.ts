import type { DashboardResponse } from '../types/dashboard';
import type { WorkReport } from '../types/report';
import type { Task } from '../types/task';
import { fetchDashboard } from './dashboardApi';
import { fetchReports } from './reportsApi';
import { fetchTasks } from './tasksApi';

interface Workspace {
  dashboard: DashboardResponse;
  tasks: Task[];
  reports: WorkReport[];
}

type BootstrapResponse = { mode: 'demo'; data: Workspace } | { mode: 'normal' };

export async function fetchWorkspace(): Promise<Workspace> {
  const response = await fetch('/api/demo/bootstrap', { headers: { Accept: 'application/json' } });
  if (!response.ok) {
    throw new Error('デモの初期データを読み込めませんでした。時間をおいて再度お試しください。');
  }

  const bootstrap = (await response.json()) as BootstrapResponse;
  if (bootstrap.mode === 'demo') return bootstrap.data;
  if (bootstrap.mode !== 'normal') throw new Error('初期データの形式を確認できませんでした。');

  const [dashboard, tasks, reports] = await Promise.all([
    fetchDashboard(), fetchTasks({ status: '', priority: '' }), fetchReports(),
  ]);
  return { dashboard, tasks, reports };
}
