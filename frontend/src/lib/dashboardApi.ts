import type { DashboardResponse } from '../types/dashboard';

export async function fetchDashboard(): Promise<DashboardResponse> {
  const response = await fetch('/api/dashboard', {
    headers: { Accept: 'application/json' },
  });

  if (!response.ok) {
    throw new Error(`ダッシュボードAPIがエラーを返しました（HTTP ${response.status}）。`);
  }

  return (await response.json()) as DashboardResponse;
}
