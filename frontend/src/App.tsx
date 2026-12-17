import { useEffect, useMemo, useRef, useState } from 'react';
import { AIInsights } from './components/AIInsights';
import { Header } from './components/Header';
import { RecentReports } from './components/RecentReports';
import { RecentTasks } from './components/RecentTasks';
import { Sidebar } from './components/Sidebar';
import { StatCard } from './components/StatCard';
import { fetchWorkspace } from './lib/workspaceApi';
import { AIAnalysisPage } from './pages/AIAnalysisPage';
import { ReportsPage } from './pages/ReportsPage';
import { TasksPage } from './pages/TasksPage';
import type { DashboardLoadState, DashboardResponse, DashboardStatistics } from './types/dashboard';
import type { ActivePage } from './types/navigation';
import type { WeeklyInsightsResult } from './types/weeklyInsights';
import type { WeeklyReportResult } from './types/weeklyReport';
import type { Task, TaskInput, TaskStatus } from './types/task';
import type { StoredDemoReportAiAnalysis, WorkReport as ReportRecord, WorkReportInput } from './types/report';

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

function getCurrentPage(): ActivePage {
  if (window.location.hash === '#tasks') return 'tasks';
  if (window.location.hash === '#reports') return 'reports';
  if (window.location.hash === '#ai-analysis') return 'ai-analysis';
  return 'overview';
}

function App() {
  const [activePage, setActivePage] = useState<ActivePage>(getCurrentPage);
  const [taskCreateRequest, setTaskCreateRequest] = useState(0);
  const [dashboard, setDashboard] = useState<DashboardResponse | null>(null);
  const [tasks, setTasks] = useState<Task[]>([]);
  const [reports, setReports] = useState<ReportRecord[]>([]);
  const [reportAiResults, setReportAiResults] = useState<Partial<Record<number, StoredDemoReportAiAnalysis>>>({});
  const [loadState, setLoadState] = useState<DashboardLoadState>('loading');
  const [loadError, setLoadError] = useState<string | null>(null);
  const nextTaskId = useRef(1);
  const nextReportId = useRef(1);
  const [weeklyInsightsResult, setWeeklyInsightsResult] = useState<WeeklyInsightsResult | null>(null);
  const [weeklyReportResult, setWeeklyReportResult] = useState<WeeklyReportResult | null>(null);

  useEffect(() => {
    const updatePage = () => setActivePage(getCurrentPage());
    window.addEventListener('hashchange', updatePage);
    return () => window.removeEventListener('hashchange', updatePage);
  }, []);

  useEffect(() => {
    let active = true;

    fetchWorkspace()
      .then(({ dashboard: dashboardResponse, tasks: taskResponse, reports: reportResponse }) => {
        if (!active) return;
        setDashboard(dashboardResponse);
        setTasks(taskResponse);
        setReports(reportResponse);
        nextTaskId.current = Math.max(0, ...taskResponse.map((task) => task.id)) + 1;
        nextReportId.current = Math.max(0, ...reportResponse.map((report) => report.id)) + 1;
        setLoadState('success');
      })
      .catch((error: unknown) => {
        if (active) {
          setLoadError(error instanceof Error ? error.message : dashboardErrorMessage);
          setLoadState('error');
        }
      });

    return () => {
      active = false;
    };
  }, []);

  const todayInTokyo = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Tokyo' }).format(new Date());
  const dashboardData = useMemo<DashboardResponse | null>(() => {
    if (!dashboard) return null;

    const recentTasks = [...tasks]
      .sort((a, b) => b.created_at.localeCompare(a.created_at) || b.id - a.id)
      .slice(0, 5)
      .map(({ title, description, status, priority, due_date }) => ({ title, description, status, priority, due_date }));
    const recentReports = [...reports]
      .sort((a, b) => b.created_at.localeCompare(a.created_at) || b.id - a.id)
      .slice(0, 5)
      .map((report) => {
        const title = report.content.replace(/\s+/g, ' ').trim();
        return {
          title: title.length > 60 ? `${title.slice(0, 57)}...` : title,
          content: report.content,
          work_date: report.work_date,
          task_title: report.task_title,
        };
      });

    return {
      statistics: {
        total_tasks: tasks.length,
        in_progress: tasks.filter((task) => task.status === 'in_progress').length,
        completed: tasks.filter((task) => task.status === 'completed').length,
        overdue: tasks.filter((task) => task.due_date !== null && task.due_date < todayInTokyo && task.status !== 'completed').length,
      },
      recent_tasks: recentTasks,
      recent_work_reports: recentReports,
      ai_insights: dashboard.ai_insights,
    };
  }, [dashboard, reports, tasks, todayInTokyo]);

  function createTask(input: TaskInput) {
    const now = new Date().toISOString();
    const newTask: Task = {
      id: nextTaskId.current++,
      user_id: tasks[0]?.user_id ?? 0,
      ...input,
      created_at: now,
      updated_at: now,
    };
    setTasks((current) => [newTask, ...current]);
  }

  function updateTask(taskId: number, input: TaskInput) {
    const now = new Date().toISOString();
    setTasks((current) => current.map((task) => task.id === taskId ? { ...task, ...input, updated_at: now } : task));
    setReports((current) => current.map((report) => report.task_id === taskId
      ? { ...report, task_title: input.title, updated_at: now }
      : report));
    setReportAiResults((current) => {
      const next = { ...current };
      reports.filter((report) => report.task_id === taskId).forEach((report) => delete next[report.id]);
      return next;
    });
  }

  function updateTaskStatus(taskId: number, status: TaskStatus) {
    setTasks((current) => current.map((task) => task.id === taskId ? { ...task, status, updated_at: new Date().toISOString() } : task));
  }

  function deleteTask(taskId: number) {
    setTasks((current) => current.filter((task) => task.id !== taskId));
    setReports((current) => current.map((report) => report.task_id === taskId ? { ...report, task_id: null, task_title: null, updated_at: new Date().toISOString() } : report));
    setReportAiResults((current) => {
      const next = { ...current };
      reports.filter((report) => report.task_id === taskId).forEach((report) => delete next[report.id]);
      return next;
    });
  }

  function createReport(input: WorkReportInput) {
    const now = new Date().toISOString();
    const report: ReportRecord = {
      id: nextReportId.current++,
      ...input,
      task_title: tasks.find((task) => task.id === input.task_id)?.title ?? null,
      created_at: now,
      updated_at: now,
    };
    setReports((current) => [report, ...current]);
  }

  function updateReport(reportId: number, input: WorkReportInput) {
    setReports((current) => current.map((report) => report.id === reportId ? {
      ...report,
      ...input,
      task_title: tasks.find((task) => task.id === input.task_id)?.title ?? null,
      updated_at: new Date().toISOString(),
    } : report));
    setReportAiResults((current) => {
      const next = { ...current };
      delete next[reportId];
      return next;
    });
  }

  function deleteReport(reportId: number) {
    setReports((current) => current.filter((report) => report.id !== reportId));
    setReportAiResults((current) => {
      const next = { ...current };
      delete next[reportId];
      return next;
    });
  }

  function openTaskCreation() {
    setTaskCreateRequest((request) => request + 1);
    if (window.location.hash !== '#tasks') window.location.hash = '#tasks';
  }

  const pageThemeClass = activePage === 'tasks'
    ? ' theme-tasks'
    : activePage === 'reports'
      ? ' theme-reports'
      : activePage === 'ai-analysis'
        ? ' theme-ai-analysis'
        : '';

  return (
    <div className={`app-shell${pageThemeClass}`} id="overview">
      <Sidebar activePage={activePage} />
      <div className="main-column">
        <Header activePage={activePage} />
        {activePage === 'ai-analysis' ? <AIAnalysisPage
          insights={dashboardData?.ai_insights ?? []}
          loadState={loadState}
          tasks={tasks}
          reports={reports}
          weeklyInsightsResult={weeklyInsightsResult}
          onWeeklyInsightsResultChange={setWeeklyInsightsResult}
          weeklyReportResult={weeklyReportResult}
          onWeeklyReportResultChange={setWeeklyReportResult}
        /> : activePage === 'reports' ? <ReportsPage reports={reports} tasks={tasks} loadState={loadState} loadError={loadError} analysisResults={reportAiResults} onAnalysisResultChange={(reportId, value) => setReportAiResults((current) => ({ ...current, [reportId]: value }))} onCreateReport={createReport} onUpdateReport={updateReport} onDeleteReport={deleteReport} /> : activePage === 'tasks' ? <TasksPage tasks={tasks} loadState={loadState} loadError={loadError} onCreateTask={createTask} onUpdateTask={updateTask} onUpdateTaskStatus={updateTaskStatus} onDeleteTask={deleteTask} createRequest={taskCreateRequest} onCreateRequestHandled={() => setTaskCreateRequest(0)} /> : <main className="dashboard-main">
          <section className="welcome-row">
            <div><span className="section-kicker">2026年12月16日（火）</span><h1>こんにちは、ユーザーさん <span>✦</span></h1><p>今日のワークスペースの状況をお知らせします。</p></div>
            <button className="primary-button" type="button" onClick={openTaskCreation} disabled={loadState !== 'success'}><span className="button-plus">＋</span> 新規作成</button>
          </section>
          {loadState === 'error' && <p className="dashboard-error" role="alert">{loadError ?? dashboardErrorMessage}</p>}
          <section className="statistics-grid" aria-label="タスクの集計">
            {statisticCards.map((card) => (
              <StatCard
                key={card.key}
                label={card.label}
                value={dashboardData ? dashboardData.statistics[card.key] : loadState === 'loading' ? '…' : '—'}
                note={card.note}
                icon={card.icon}
                tone={card.tone}
              />
            ))}
          </section>
          <RecentTasks tasks={dashboardData?.recent_tasks ?? []} loadState={loadState} />
          <div className="lower-grid">
            <RecentReports reports={dashboardData?.recent_work_reports ?? []} loadState={loadState} />
            <AIInsights insights={dashboardData?.ai_insights ?? []} loadState={loadState} />
          </div>
          <footer className="dashboard-footer"><span>WorkFlow AI</span><span>大切な仕事に、ゆとりを。</span><span>たった今更新</span></footer>
        </main>}
      </div>
    </div>
  );
}

export default App;
