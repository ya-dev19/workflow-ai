import { useEffect, useState } from 'react';
import { AIInsights } from './components/AIInsights';
import { Header } from './components/Header';
import { RecentReports } from './components/RecentReports';
import { RecentTasks } from './components/RecentTasks';
import { Sidebar } from './components/Sidebar';
import { StatCard } from './components/StatCard';
import { fetchDashboard } from './lib/dashboardApi';
import { ReportsPage } from './pages/ReportsPage';
import { TasksPage } from './pages/TasksPage';
import type { DashboardLoadState, DashboardResponse, DashboardStatistics } from './types/dashboard';

const statisticCards = [
  { key: 'total_tasks', label: 'タスク総数', note: 'ワークスペース全体', icon: 'tasks' as const, tone: 'blue' as const },
  { key: 'in_progress', label: '進行中', note: '対応中のタスク', icon: 'clock' as const, tone: 'violet' as const },
  { key: 'completed', label: '完了', note: '完了したタスク', icon: 'check' as const, tone: 'green' as const },
  { key: 'overdue', label: '期限超過', note: '確認が必要です', icon: 'alert' as const, tone: 'orange' as const },
] satisfies Array<{
  key: keyof DashboardStatistics;
  label: string;
  note: string;
  icon: 'tasks' | 'clock' | 'check' | 'alert';
  tone: 'blue' | 'violet' | 'green' | 'orange';
}>;

const dashboardErrorMessage = 'ダッシュボード情報を読み込めませんでした。接続を確認して、もう一度お試しください。';

type ActivePage = 'overview' | 'tasks' | 'reports';

function getCurrentPage(): ActivePage {
  if (window.location.hash === '#tasks') return 'tasks';
  if (window.location.hash === '#reports') return 'reports';
  return 'overview';
}

function App() {
  const [activePage, setActivePage] = useState<ActivePage>(getCurrentPage);
  const [taskCreateRequest, setTaskCreateRequest] = useState(0);
  const [dashboard, setDashboard] = useState<DashboardResponse | null>(null);
  const [loadState, setLoadState] = useState<DashboardLoadState>('loading');

  useEffect(() => {
    const updatePage = () => setActivePage(getCurrentPage());
    window.addEventListener('hashchange', updatePage);
    return () => window.removeEventListener('hashchange', updatePage);
  }, []);

  useEffect(() => {
    let active = true;

    fetchDashboard()
      .then((response) => {
        if (!active) return;
        setDashboard(response);
        setLoadState('success');
      })
      .catch(() => {
        if (active) setLoadState('error');
      });

    return () => {
      active = false;
    };
  }, []);

  const statistics = dashboard?.statistics;

  function openTaskCreation() {
    setTaskCreateRequest((request) => request + 1);
    if (window.location.hash !== '#tasks') window.location.hash = '#tasks';
  }

  return (
    <div className="app-shell" id="overview">
      <Sidebar activePage={activePage} />
      <div className="main-column">
        <Header activePage={activePage} />
        {activePage === 'reports' ? <ReportsPage /> : activePage === 'tasks' ? <TasksPage createRequest={taskCreateRequest} onCreateRequestHandled={() => setTaskCreateRequest(0)} /> : <main className="dashboard-main">
          <section className="welcome-row">
            <div><span className="section-kicker">2026年12月16日（火）</span><h1>こんにちは、ユーザーさん <span>✦</span></h1><p>今日のワークスペースの状況をお知らせします。</p></div>
            <button className="primary-button" type="button" onClick={openTaskCreation}><span className="button-plus">＋</span> 新規作成</button>
          </section>
          {loadState === 'error' && <p className="dashboard-error" role="alert">{dashboardErrorMessage}</p>}
          <section className="statistics-grid" aria-label="タスクの集計">
            {statisticCards.map((card) => (
              <StatCard
                key={card.key}
                label={card.label}
                value={statistics ? statistics[card.key] : loadState === 'loading' ? '…' : '—'}
                note={card.note}
                icon={card.icon}
                tone={card.tone}
              />
            ))}
          </section>
          <RecentTasks tasks={dashboard?.recent_tasks ?? []} loadState={loadState} />
          <div className="lower-grid">
            <RecentReports reports={dashboard?.recent_work_reports ?? []} loadState={loadState} />
            <AIInsights insights={dashboard?.ai_insights ?? []} loadState={loadState} />
          </div>
          <footer className="dashboard-footer"><span>WorkFlow AI</span><span>大切な仕事に、ゆとりを。</span><span>たった今更新</span></footer>
        </main>}
      </div>
    </div>
  );
}

export default App;
