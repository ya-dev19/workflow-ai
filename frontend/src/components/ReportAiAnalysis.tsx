import { useEffect, useState } from 'react';
import { Icon } from './Icon';
import { analyzeReport, fetchReportAiResults } from '../lib/reportsApi';
import type { ReportAiResult } from '../types/report';

interface ReportAiAnalysisProps {
  reportId: number;
}

function formatAnalyzedAt(date: string): string {
  return new Date(date).toLocaleString('ja-JP', {
    year: 'numeric',
    month: 'numeric',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

export function ReportAiAnalysis({ reportId }: ReportAiAnalysisProps) {
  const [result, setResult] = useState<ReportAiResult | null>(null);
  const [loadingHistory, setLoadingHistory] = useState(true);
  const [analyzing, setAnalyzing] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    setLoadingHistory(true);
    setError(null);

    fetchReportAiResults(reportId, controller.signal)
      .then((results) => setResult(results[0] ?? null))
      .catch((cause: unknown) => {
        if (controller.signal.aborted) return;
        setError(cause instanceof Error ? cause.message : 'AI分析履歴を読み込めませんでした。');
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoadingHistory(false);
      });

    return () => controller.abort();
  }, [reportId]);

  async function handleAnalyze() {
    setAnalyzing(true);
    setError(null);
    try {
      const latestResult = await analyzeReport(reportId);
      setResult(latestResult);
    } catch (cause: unknown) {
      setError(cause instanceof Error ? cause.message : 'AI分析に失敗しました。時間をおいて再度お試しください。');
    } finally {
      setAnalyzing(false);
    }
  }

  return (
    <section className="report-ai-section" aria-label="作業報告のAI分析">
      <div className="report-ai-toolbar">
        <div className="report-ai-heading">
          <span className="report-ai-icon"><Icon name="sparkle" size={16} /></span>
          <div><strong>AI分析</strong><small>要約・問題点・改善提案</small></div>
        </div>
        <button className="report-ai-button" type="button" onClick={() => void handleAnalyze()} disabled={analyzing || loadingHistory}>
          {analyzing ? '分析中…' : result ? '再分析' : 'AI分析'}
        </button>
      </div>

      {error && <p className="report-ai-error" role="alert">{error}</p>}
      {loadingHistory ? (
        <p className="report-ai-state" role="status">保存済みの分析結果を確認しています…</p>
      ) : result ? (
        <div className="report-ai-result" aria-live="polite" key={result.id}>
          <div className="report-ai-result-meta"><span>最新の分析結果</span><time dateTime={result.created_at}>{formatAnalyzedAt(result.created_at)}</time></div>
          <div className="report-ai-result-grid">
            <section className="report-ai-result-card report-ai-summary"><h4>要約</h4><p>{result.summary || '要約はありません。'}</p></section>
            <section className="report-ai-result-card report-ai-issues"><h4>問題点</h4>
              {result.issues?.length ? <ul>{result.issues.map((issue, index) => <li key={`${index}-${issue}`}>{issue}</li>)}</ul> : <p>問題点は見つかりませんでした。</p>}
            </section>
            <section className="report-ai-result-card report-ai-suggestions"><h4>改善提案</h4>
              {result.improvement_suggestions?.length ? <ul>{result.improvement_suggestions.map((suggestion, index) => <li key={`${index}-${suggestion}`}>{suggestion}</li>)}</ul> : <p>改善提案はありません。</p>}
            </section>
          </div>
        </div>
      ) : (
        <p className="report-ai-state">AI分析結果はまだありません。「AI分析」から分析を実行できます。</p>
      )}
    </section>
  );
}
