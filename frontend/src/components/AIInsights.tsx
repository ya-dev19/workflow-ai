import { useRef, useState } from 'react';
import { Icon } from './Icon';
import { analyzeDemoWeeklyInsights } from '../lib/weeklyInsightsApi';
import { generateDemoWeeklyReport } from '../lib/weeklyReportApi';
import type { DashboardAIInsight, DashboardLoadState, JsonValue } from '../types/dashboard';
import type { InsightPriority, WeeklyImprovementPriority, WeeklyInsightsResult } from '../types/weeklyInsights';
import type { WeeklyReportResult } from '../types/weeklyReport';
import type { Task } from '../types/task';
import type { WorkReport } from '../types/report';

interface AIInsightsProps {
  insights: DashboardAIInsight[];
  loadState: DashboardLoadState;
  mode?: 'overview' | 'weekly';
  weeklyReports?: WorkReport[];
  weeklyTasks?: Task[];
  weeklyInsightsResult?: WeeklyInsightsResult | null;
  onWeeklyInsightsResultChange?: (result: WeeklyInsightsResult) => void;
  weeklyReportResult?: WeeklyReportResult | null;
  onWeeklyReportResultChange?: (result: WeeklyReportResult) => void;
}

interface InsightListCardProps {
  title: string;
  items: string[];
  emptyMessage: string;
  tone?: 'issue' | 'suggestion';
}

const priorityLabels: Record<InsightPriority, string> = {
  high: '高',
  medium: '中',
  low: '低',
};

function valueToText(value: JsonValue): string {
  if (typeof value === 'string') return value;
  if (value === null) return '';
  if (typeof value === 'number' || typeof value === 'boolean') return String(value);
  return JSON.stringify(value) ?? '';
}

function toItems(value: JsonValue | null): string[] {
  if (value === null) return [];
  const values = Array.isArray(value)
    ? value
    : typeof value === 'object'
      ? Object.values(value)
      : [value];

  return values.map(valueToText).filter((text) => text.length > 0);
}

function insightStateMessage(loadState: DashboardLoadState): string {
  if (loadState === 'loading') return '個別のAI分析結果を読み込み中です…';
  if (loadState === 'error') return '個別のAI分析結果を読み込めませんでした。';
  return '個別のAI分析結果はまだありません。';
}

function formatDate(date: string): string {
  const [year, month, day] = date.split('-');
  return `${year}年${Number(month)}月${Number(day)}日`;
}

function WeeklyReportList({ title, items, emptyMessage }: { title: string; items: string[]; emptyMessage: string }) {
  return (
    <article className="weekly-report-card weekly-report-list-card">
      <h4>{title}</h4>
      {items.length > 0 ? (
        <ul>{items.map((item, index) => <li key={`${title}-${index}-${item}`}>{item}</li>)}</ul>
      ) : <p className="weekly-report-empty">{emptyMessage}</p>}
    </article>
  );
}

function WeeklyReportView({ result }: { result: WeeklyReportResult }) {
  const metrics = result.metrics;
  const metricCards = [
    { label: '作業報告数', value: metrics.work_report_count, note: '今週の報告' },
    { label: 'タスク関連報告', value: metrics.linked_report_count, note: 'タスクに紐づく報告' },
    { label: '今週作成したタスク', value: metrics.tasks_created_count, note: '期間内に作成' },
    { label: '今週が期限のタスク', value: metrics.tasks_due_this_week_count, note: '期限日が今週' },
    { label: '未着手', value: metrics.current_task_status_counts.pending, note: '現在の状態' },
    { label: '進行中', value: metrics.current_task_status_counts.in_progress, note: '現在の状態' },
    { label: '完了', value: metrics.current_task_status_counts.completed, note: '現在の状態' },
  ];

  return (
    <div className="weekly-report-results" aria-live="polite">
      <div className="weekly-report-meta">
        <span>{formatDate(result.period.start_date)}〜{formatDate(result.period.end_date)}</span>
        <span>集計基準：日本時間</span>
      </div>
      {result.report_count_limited && (
        <p className="weekly-report-limit-note">報告が30件を超えたため、直近30件を文章生成に使用しました。件数などの集計値は今週の全件を対象にしています。</p>
      )}
      <section className="weekly-report-metrics-section" aria-labelledby="weekly-report-metrics-heading">
        <div className="weekly-report-subheading">
          <h4 id="weekly-report-metrics-heading">業務実績</h4>
          <span>タスク状態は現在時点の件数です</span>
        </div>
        <div className="weekly-report-metrics">
          {metricCards.map((card) => (
            <article className="weekly-report-metric-card" key={card.label}>
              <span>{card.label}</span>
              <strong>{card.value}<small>件</small></strong>
              <em>{card.note}</em>
            </article>
          ))}
        </div>
      </section>
      <article className="weekly-report-card weekly-report-summary">
        <h4>週間総括</h4>
        <p>{result.weekly_summary}</p>
      </article>
      <div className="weekly-report-content-grid">
        <WeeklyReportList title="主な実績" items={result.accomplishments} emptyMessage="実績としてまとめられる項目はありませんでした。" />
        <WeeklyReportList title="課題" items={result.challenges} emptyMessage="報告から確認できる課題はありませんでした。" />
        <WeeklyReportList title="翌週の注力事項" items={result.next_week_focus} emptyMessage="翌週の注力事項はありませんでした。" />
      </div>
    </div>
  );
}

function InsightListCard({ title, items, emptyMessage, tone = 'issue' }: InsightListCardProps) {
  return (
    <article className={`weekly-insight-card weekly-insight-list-card ${tone}`}>
      <h4>{title}</h4>
      {items.length > 0 ? (
        <ul>{items.map((item, index) => <li key={`${index}-${item}`}>{item}</li>)}</ul>
      ) : <p className="weekly-insight-empty">{emptyMessage}</p>}
    </article>
  );
}

function PriorityCard({ item, index }: { item: WeeklyImprovementPriority; index: number }) {
  return (
    <article className="weekly-priority-card" key={`${item.priority}-${item.title}-${index}`}>
      <div className="weekly-priority-title-row">
        <span className={`weekly-priority-badge priority-${item.priority}`}>{priorityLabels[item.priority]}優先</span>
        <h4>{item.title}</h4>
      </div>
      <p><strong>理由</strong>{item.reason}</p>
      <p><strong>提案</strong>{item.suggestion}</p>
    </article>
  );
}

function WeeklyInsightsView({ result }: { result: WeeklyInsightsResult }) {
  return (
    <div className="weekly-insights-results" aria-live="polite">
      <div className="weekly-insights-meta">
        <span>{formatDate(result.period.start_date)}〜{formatDate(result.period.end_date)}</span>
        <span>{result.analyzed_report_count}件を分析</span>
      </div>
      {result.report_count_limited && (
        <p className="weekly-insights-limit-note">報告が30件を超えたため、直近30件を分析しました。</p>
      )}
      <article className="weekly-insight-card weekly-summary-card">
        <h4>今週の業務状況</h4>
        <p>{result.weekly_summary}</p>
      </article>
      <div className="weekly-insights-grid">
        <InsightListCard title="問題傾向" items={result.problem_trends} emptyMessage="問題傾向は確認されませんでした。" />
        <InsightListCard title="繰り返し発生する問題" items={result.recurring_issues} emptyMessage="繰り返し発生する問題は確認されませんでした。" />
        <InsightListCard title="業務上のボトルネック" items={result.bottlenecks} emptyMessage="ボトルネックは確認されませんでした。" />
        <InsightListCard title="全体改善提案" items={result.overall_suggestions} emptyMessage="全体への改善提案はありません。" tone="suggestion" />
      </div>
      <section className="weekly-priorities-section" aria-labelledby="weekly-priorities-heading">
        <div className="weekly-priorities-heading">
          <h4 id="weekly-priorities-heading">改善優先順位</h4>
          <span>優先度順</span>
        </div>
        {result.improvement_priorities.length > 0 ? (
          <div className="weekly-priorities-list">
            {result.improvement_priorities.map((item, index) => <PriorityCard item={item} index={index} key={`${item.priority}-${item.title}-${index}`} />)}
          </div>
        ) : <p className="weekly-insight-empty weekly-priorities-empty">優先して取り組む改善項目はありません。</p>}
      </section>
    </div>
  );
}

export function AIInsights({
  insights,
  loadState,
  mode = 'overview',
  weeklyReports = [],
  weeklyTasks = [],
  weeklyInsightsResult = null,
  onWeeklyInsightsResultChange,
  weeklyReportResult = null,
  onWeeklyReportResultChange,
}: AIInsightsProps) {
  const [weeklyReportState, setWeeklyReportState] = useState<'idle' | 'loading' | 'success' | 'error'>(
    () => weeklyReportResult ? 'success' : 'idle',
  );
  const [weeklyReportError, setWeeklyReportError] = useState<string | null>(null);
  const weeklyReportRequestInProgress = useRef(false);
  const [weeklyState, setWeeklyState] = useState<'idle' | 'loading' | 'success' | 'error'>(
    () => weeklyInsightsResult ? 'success' : 'idle',
  );
  const [weeklyError, setWeeklyError] = useState<string | null>(null);
  const insightCount = insights.length;

  async function handleWeeklyAnalysis() {
    setWeeklyState('loading');
    setWeeklyError(null);
    try {
      const result = await analyzeDemoWeeklyInsights({
        reports: weeklyReports.map(({ content, work_date, task_title }) => ({ content, work_date, task_title })),
        tasks: weeklyTasks.map(({ title, description, status, priority, due_date }) => ({ title, description, status, priority, due_date })),
      });
      onWeeklyInsightsResultChange?.(result);
      setWeeklyState('success');
    } catch (error: unknown) {
      setWeeklyError(error instanceof Error ? error.message : '週次AI分析を取得できませんでした。時間をおいて再度お試しください。');
      setWeeklyState('error');
    }
  }

  async function handleWeeklyReportGeneration() {
    if (weeklyReportRequestInProgress.current) return;

    weeklyReportRequestInProgress.current = true;
    setWeeklyReportState('loading');
    setWeeklyReportError(null);
    try {
      const result = await generateDemoWeeklyReport({
        reports: weeklyReports.map(({ content, work_date, task_title }) => ({ content, work_date, task_title })),
        tasks: weeklyTasks.map(({ title, description, status, priority, due_date, created_at }) => ({
          title,
          description,
          status,
          priority,
          due_date,
          created_at,
        })),
      });
      onWeeklyReportResultChange?.(result);
      setWeeklyReportState('success');
    } catch (error: unknown) {
      setWeeklyReportError(error instanceof Error ? error.message : '週次レポートを生成できませんでした。時間をおいて再度お試しください。');
      setWeeklyReportState('error');
    } finally {
      weeklyReportRequestInProgress.current = false;
    }
  }

  return (
    <section className={`insights-panel${mode === 'weekly' ? ' weekly-analysis-panel' : ''}`} id={mode === 'overview' ? 'ai-insights' : undefined}>
      <div className="insights-header">
        <div className="insights-title-wrap"><span className="insights-mark"><Icon name="sparkle" size={19} /></span><div><div className="eyebrow">WORKFLOW AI <span>•</span> {mode === 'weekly' ? '週次AI分析' : '個別AI分析'}</div><h2>{mode === 'weekly' ? '今週の業務を分析・報告します。' : '作業報告から得られた分析結果'}</h2></div></div>
        <button className="insight-menu" type="button" aria-label="AI分析のその他の操作"><Icon name="more" size={18} /></button>
      </div>
      <p className="insights-intro">{mode === 'weekly' ? '週次AI分析と週次レポートを、それぞれの目的に合わせて作成します。' : '作業報告ごとの要約、問題点、改善提案を表示します。週次分析はAI分析ページで確認できます。'}</p>

      {mode === 'weekly' && <>
      <section className="weekly-insights-section" aria-labelledby="weekly-insights-heading">
        <div className="weekly-insights-section-heading">
          <div><span className="weekly-insights-kicker">週次・複数報告の横断分析</span><h3 id="weekly-insights-heading">今週のAI分析</h3></div>
          <button className="weekly-insights-button" type="button" onClick={() => void handleWeeklyAnalysis()} disabled={weeklyState === 'loading'}>
            {weeklyState === 'loading' ? <><span className="weekly-insights-spinner" aria-hidden="true" />分析中…</> : '今週の業務を分析する'}
          </button>
        </div>

        {weeklyState === 'idle' && <p className="weekly-insights-state">今週（月曜日から日曜日まで）の作業報告を分析します。ボタンを押すと分析を開始します。</p>}
        {weeklyState === 'loading' && <p className="weekly-insights-state" role="status">今週の作業報告を分析しています。しばらくお待ちください…</p>}
        {weeklyState === 'error' && weeklyError && <p className="weekly-insights-error" role="alert">{weeklyError}</p>}
        {weeklyState === 'success' && weeklyInsightsResult && <WeeklyInsightsView result={weeklyInsightsResult} />}
      </section>

      <section className="weekly-report-section" aria-labelledby="weekly-report-heading">
        <div className="weekly-report-section-heading">
          <div><span className="weekly-report-kicker">週次・業務実績レポート</span><h3 id="weekly-report-heading">週次レポート</h3></div>
          <button className="weekly-report-button" type="button" onClick={() => void handleWeeklyReportGeneration()} disabled={weeklyReportState === 'loading'}>
            {weeklyReportState === 'loading' ? <><span className="weekly-report-spinner" aria-hidden="true" />生成中…</> : '週次レポートを生成する'}
          </button>
        </div>
        {weeklyReportState === 'idle' && <p className="weekly-report-state">今週のタスク集計と作業報告から、週間総括・実績・課題・翌週の注力事項をまとめます。</p>}
        {weeklyReportState === 'loading' && <p className="weekly-report-state" role="status">今週の業務実績を集計し、レポートを作成しています…</p>}
        {weeklyReportState === 'error' && weeklyReportError && <p className="weekly-report-error" role="alert">{weeklyReportError}</p>}
        {weeklyReportState === 'success' && weeklyReportResult && <WeeklyReportView result={weeklyReportResult} />}
      </section>
      </>}

      {mode === 'overview' && <section className="individual-insights-section" aria-labelledby="individual-insights-heading">
        <div className="individual-insights-heading">
          <div><h3 id="individual-insights-heading">個別報告のAI分析</h3><p>作業報告ごとに保存された分析結果です。週次分析とは別の情報です。</p></div>
          <span>{insightCount}件</span>
        </div>
        <div className="insight-items">
          {insightCount === 0 ? <p className="panel-state">{insightStateMessage(loadState)}</p> : insights.map((insight, index) => {
            const issues = toItems(insight.issues);
            const suggestions = toItems(insight.improvement_suggestions);

            return (
              <article className="insight-result" key={`${insight.summary ?? 'analysis'}-${index}`}>
                {insight.summary && (
                  <div className="insight-item recommendation">
                    <span className="insight-item-icon"><Icon name="sparkle" size={17} /></span>
                    <div><span className="insight-kind">AIによる要約</span><p>{insight.summary}</p></div>
                  </div>
                )}
                {issues.map((issue, itemIndex) => (
                  <div className="insight-item issue" key={`issue-${itemIndex}`}>
                    <span className="insight-item-icon"><Icon name="alert" size={17} /></span>
                    <div><span className="insight-kind">見つかった問題点</span><p>{issue}</p></div>
                  </div>
                ))}
                {suggestions.map((suggestion, itemIndex) => (
                  <div className="insight-item recommendation" key={`suggestion-${itemIndex}`}>
                    <span className="insight-item-icon"><Icon name="trend" size={17} /></span>
                    <div><span className="insight-kind">改善の提案</span><p>{suggestion}</p></div>
                  </div>
                ))}
              </article>
            );
          })}
        </div>
        <div className="insights-footer"><span><i /> {insightCount}件の個別AI分析結果</span><a href="#ai-insights">分析結果を詳しく見る <Icon name="arrow" size={14} /></a></div>
      </section>}
    </section>
  );
}
