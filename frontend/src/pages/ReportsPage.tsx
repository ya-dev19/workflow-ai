import { Fragment, useEffect, useState } from 'react';
import { Icon } from '../components/Icon';
import { ReportAiAnalysis } from '../components/ReportAiAnalysis';
import { ReportForm } from '../components/ReportForm';
import { createReport, deleteReport, fetchReport, fetchReports, updateReport } from '../lib/reportsApi';
import type { WorkReport, WorkReportInput } from '../types/report';

type LoadState = 'loading' | 'error' | 'success';

function formatWorkDate(date: string): string {
  return new Date(`${date}T00:00:00`).toLocaleDateString('ja-JP', { year: 'numeric', month: 'long', day: 'numeric' });
}

function formatCreatedAt(date: string): string {
  return new Date(date).toLocaleString('ja-JP', { year: 'numeric', month: 'numeric', day: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function ReportsPage() {
  const [reports, setReports] = useState<WorkReport[]>([]);
  const [loadState, setLoadState] = useState<LoadState>('loading');
  const [loadError, setLoadError] = useState<string | null>(null);
  const [refreshKey, setRefreshKey] = useState(0);
  const [formOpen, setFormOpen] = useState(false);
  const [formReport, setFormReport] = useState<WorkReport | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [loadingReportId, setLoadingReportId] = useState<number | null>(null);
  const [deletingReport, setDeletingReport] = useState<WorkReport | null>(null);
  const [deleting, setDeleting] = useState(false);

  useEffect(() => {
    const controller = new AbortController();
    setLoadState('loading');
    setLoadError(null);

    fetchReports(controller.signal)
      .then((result) => {
        const sortedReports = [...result].sort((a, b) => b.work_date.localeCompare(a.work_date) || b.id - a.id);
        setReports(sortedReports);
        setLoadState('success');
      })
      .catch((error: unknown) => {
        if (controller.signal.aborted) return;
        setLoadError(error instanceof Error ? error.message : '作業報告を読み込めませんでした。');
        setLoadState('error');
      });

    return () => controller.abort();
  }, [refreshKey]);

  function openCreateForm() {
    setFormReport(null);
    setFormError(null);
    setFormOpen(true);
  }

  async function openEditForm(reportId: number) {
    setLoadingReportId(reportId);
    setLoadError(null);
    try {
      const report = await fetchReport(reportId);
      setFormReport(report);
      setFormError(null);
      setFormOpen(true);
    } catch (error) {
      setLoadError(error instanceof Error ? error.message : '作業報告を取得できませんでした。');
    } finally {
      setLoadingReportId(null);
    }
  }

  async function handleSubmit(input: WorkReportInput) {
    setSaving(true);
    setFormError(null);
    try {
      if (formReport) await updateReport(formReport.id, input);
      else await createReport(input);
      setFormOpen(false);
      setFormReport(null);
      setRefreshKey((key) => key + 1);
    } catch (error) {
      setFormError(error instanceof Error ? error.message : '作業報告を保存できませんでした。');
    } finally {
      setSaving(false);
    }
  }

  async function handleDelete() {
    if (!deletingReport) return;
    setDeleting(true);
    setLoadError(null);
    try {
      await deleteReport(deletingReport.id);
      setDeletingReport(null);
      setRefreshKey((key) => key + 1);
    } catch (error) {
      setLoadError(error instanceof Error ? error.message : '作業報告を削除できませんでした。');
      setDeletingReport(null);
    } finally {
      setDeleting(false);
    }
  }

  function closeForm() {
    if (saving) return;
    setFormOpen(false);
    setFormReport(null);
    setFormError(null);
  }

  return (
    <main className="dashboard-main reports-page" id="reports">
      <section className="welcome-row reports-welcome">
        <div><span className="section-kicker">日々の取り組みを記録</span><h1>作業報告</h1><p>作業内容と進捗を記録して、チームで共有しましょう。</p></div>
        <button className="primary-button" type="button" onClick={openCreateForm}><span className="button-plus">＋</span> 新しい報告</button>
      </section>

      {loadError && <p className="dashboard-error" role="alert">{loadError}</p>}

      <section className="panel report-management-panel" aria-labelledby="report-list-heading">
        <div className="panel-heading report-management-heading">
          <div><h2 id="report-list-heading">作業報告一覧</h2><p>{loadState === 'success' ? `${reports.length}件の報告` : '新しい作業日の報告から表示します'}</p></div>
          <span className="report-count-badge"><Icon name="reports" size={15} /> 作業日順</span>
        </div>

        {loadState === 'loading' ? <div className="task-page-state" role="status">作業報告を読み込み中です…</div> : loadState === 'error' && reports.length === 0 ? (
          <div className="task-page-state task-page-error" role="alert">作業報告を表示できませんでした。接続を確認してください。</div>
        ) : reports.length === 0 ? (
          <div className="task-empty-state"><span className="empty-task-icon"><Icon name="reports" size={22} /></span><strong>作業報告はまだありません</strong><p>最初の作業報告を登録して、日々の業務を記録しましょう。</p><button className="secondary-button" type="button" onClick={openCreateForm}>作業報告を登録する</button></div>
        ) : (
          <div className="task-table-wrap">
            <table className="task-table report-management-table">
              <thead><tr><th>作業内容</th><th>作業日</th><th>関連タスク</th><th>登録日時</th><th className="report-actions-heading">操作</th></tr></thead>
              <tbody>{reports.map((report) => (
                <Fragment key={report.id}>
                  <tr>
                    <td><div className="report-content-cell">{report.content}</div></td>
                    <td className="due-date">{formatWorkDate(report.work_date)}</td>
                    <td><span className={report.task_title ? 'report-task-name' : 'report-no-task'}>{report.task_title || 'なし'}</span></td>
                    <td><time className="report-created-at" dateTime={report.created_at}>{formatCreatedAt(report.created_at)}</time></td>
                    <td><div className="task-row-actions"><button type="button" className="task-action-button" onClick={() => void openEditForm(report.id)} disabled={loadingReportId === report.id} aria-label={`作業報告を編集: ${report.content.slice(0, 20)}`}>編集</button><button type="button" className="task-action-button task-delete-action" onClick={() => setDeletingReport(report)} aria-label={`作業報告を削除: ${report.content.slice(0, 20)}`}>削除</button></div></td>
                  </tr>
                  <tr className="report-ai-row"><td colSpan={5}><ReportAiAnalysis reportId={report.id} /></td></tr>
                </Fragment>
              ))}</tbody>
            </table>
          </div>
        )}
      </section>

      <footer className="dashboard-footer"><span>WorkFlow AI</span><span>大切な仕事に、ゆとりを。</span><span>作業報告</span></footer>

      {formOpen && <div className="task-modal-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) closeForm(); }}>
        <section className="task-modal report-modal" role="dialog" aria-modal="true" aria-labelledby="report-form-title">
          <header className="task-modal-header"><div><span className="section-kicker">作業報告</span><h2 id="report-form-title">{formReport ? '作業報告を編集' : '新しい作業報告'}</h2></div><button className="task-modal-close" type="button" onClick={closeForm} aria-label="閉じる" disabled={saving}>×</button></header>
          <ReportForm key={formReport?.id ?? 'new'} report={formReport} submitting={saving} error={formError} onCancel={closeForm} onSubmit={(input) => void handleSubmit(input)} />
        </section>
      </div>}

      {deletingReport && <div className="task-modal-backdrop" role="presentation">
        <section className="task-confirm-dialog" role="alertdialog" aria-modal="true" aria-labelledby="delete-report-title" aria-describedby="delete-report-description">
          <span className="delete-warning-icon"><Icon name="alert" size={21} /></span><h2 id="delete-report-title">作業報告を削除しますか？</h2><p id="delete-report-description">この報告と、保存済みのAI分析結果も削除されます。削除後は元に戻せません。</p>
          <div className="task-form-actions"><button className="secondary-button" type="button" onClick={() => setDeletingReport(null)} disabled={deleting}>キャンセル</button><button className="danger-button" type="button" onClick={() => void handleDelete()} disabled={deleting}>{deleting ? '削除中…' : '削除する'}</button></div>
        </section>
      </div>}
    </main>
  );
}
