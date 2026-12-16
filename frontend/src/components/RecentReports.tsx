import { Icon } from './Icon';
import type { DashboardLoadState, WorkReport } from '../types/dashboard';

interface RecentReportsProps {
  reports: WorkReport[];
  loadState: DashboardLoadState;
}

function formatWorkDate(date: string): string {
  return new Date(`${date}T00:00:00`).toLocaleDateString('ja-JP');
}

function reportStateMessage(loadState: DashboardLoadState): string {
  if (loadState === 'loading') return '作業報告を読み込み中です…';
  if (loadState === 'error') return '作業報告を読み込めませんでした。';
  return '作業報告はありません。';
}

export function RecentReports({ reports, loadState }: RecentReportsProps) {
  return (
    <section className="panel reports-panel">
      <div className="panel-heading"><div><h2>最近の作業報告</h2><p>チームからの最新の報告</p></div><a className="text-link" href="#reports">すべて見る <Icon name="arrow" size={15} /></a></div>
      <div className="report-list">{reports.length === 0 ? <p className="panel-state">{reportStateMessage(loadState)}</p> : reports.map((report) => (
        <article className="report-item" key={`${report.work_date}-${report.title}`}>
          <span className="avatar avatar-blue">報</span>
          <div className="report-body">
            <div className="report-title-row"><h3>{report.title}</h3><time>{formatWorkDate(report.work_date)}</time></div>
            <span className="report-author">{report.task_title ? `関連タスク：${report.task_title}` : 'タスクとの関連なし'}</span>
            <p>{report.content}</p>
          </div>
        </article>
      ))}</div>
      {reports.length > 0 && <div className="report-footer-link">最新の作業報告を表示しています</div>}
    </section>
  );
}
