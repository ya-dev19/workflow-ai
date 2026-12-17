import { AIInsights } from '../components/AIInsights';
import type { DashboardAIInsight, DashboardLoadState } from '../types/dashboard';
import type { WeeklyInsightsResult } from '../types/weeklyInsights';
import type { WeeklyReportResult } from '../types/weeklyReport';
import type { Task } from '../types/task';
import type { WorkReport } from '../types/report';

interface AIAnalysisPageProps {
  insights: DashboardAIInsight[];
  loadState: DashboardLoadState;
  tasks: Task[];
  reports: WorkReport[];
  weeklyInsightsResult: WeeklyInsightsResult | null;
  onWeeklyInsightsResultChange: (result: WeeklyInsightsResult) => void;
  weeklyReportResult: WeeklyReportResult | null;
  onWeeklyReportResultChange: (result: WeeklyReportResult) => void;
}

export function AIAnalysisPage({
  insights,
  loadState,
  tasks,
  reports,
  weeklyInsightsResult,
  onWeeklyInsightsResultChange,
  weeklyReportResult,
  onWeeklyReportResultChange,
}: AIAnalysisPageProps) {
  return (
    <main className="dashboard-main ai-analysis-page">
      <section className="welcome-row ai-analysis-welcome">
        <div>
          <span className="section-kicker">WORKFLOW AI ・ 業務分析</span>
          <h1>AI分析</h1>
          <p>今週の業務傾向を分析し、週間レポートを作成します。</p>
        </div>
      </section>
      <AIInsights
        insights={insights}
        loadState={loadState}
        mode="weekly"
        weeklyTasks={tasks}
        weeklyReports={reports}
        weeklyInsightsResult={weeklyInsightsResult}
        onWeeklyInsightsResultChange={onWeeklyInsightsResultChange}
        weeklyReportResult={weeklyReportResult}
        onWeeklyReportResultChange={onWeeklyReportResultChange}
      />
    </main>
  );
}
