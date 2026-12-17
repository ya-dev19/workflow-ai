import { useEffect, useRef, useState } from 'react';
import { Icon } from './Icon';
import { analyzeDemoReport } from '../lib/reportsApi';
import type { StoredDemoReportAiAnalysis } from '../types/report';

interface ReportAiAnalysisProps {
  reportId: number;
  content: string;
  workDate: string;
  taskTitle: string | null;
  result: StoredDemoReportAiAnalysis | null;
  onResultChange: (reportId: number, value: StoredDemoReportAiAnalysis) => void;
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

export function ReportAiAnalysis({ reportId, content, workDate, taskTitle, result, onResultChange }: ReportAiAnalysisProps) {
  const [analyzing, setAnalyzing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const analysisRequestId = useRef(0);

  useEffect(() => {
    analysisRequestId.current += 1;
    setError(null);
  }, [content, workDate, taskTitle]);

  async function handleAnalyze() {
    const requestId = analysisRequestId.current + 1;
    analysisRequestId.current = requestId;
    setAnalyzing(true);
    setError(null);
    try {
      const latestResult = await analyzeDemoReport({ content, work_date: workDate, task_title: taskTitle });
      if (analysisRequestId.current !== requestId) return;
      onResultChange(reportId, { result: latestResult, analyzed_at: new Date().toISOString() });
    } catch (cause: unknown) {
      if (analysisRequestId.current !== requestId) return;
      setError(cause instanceof Error ? cause.message : 'AI分析に失敗しました。時間をおいて再度お試しください。');
    } finally {
      if (analysisRequestId.current === requestId) setAnalyzing(false);
    }
  }

  return (
    <section className="report-ai-section" aria-label="作業報告のAI分析">
      <div className="report-ai-toolbar">
        <div className="report-ai-heading">
          <span className="report-ai-icon"><Icon name="sparkle" size={16} /></span>
          <div><strong>AI分析</strong><small>要約・問題点・改善提案</small></div>
        </div>
        <button className="report-ai-button" type="button" onClick={() => void handleAnalyze()} disabled={analyzing}>
          {analyzing ? '分析中…' : result ? '再分析' : 'AI分析'}
        </button>
      </div>

      {error && <p className="report-ai-error" role="alert">{error}</p>}
      {result ? (
        <div className="report-ai-result" aria-live="polite">
          <div className="report-ai-result-meta"><span>今回の分析結果（再読み込みまで保持されます）</span><time dateTime={result.analyzed_at}>{formatAnalyzedAt(result.analyzed_at)}</time></div>
          <div className="report-ai-result-grid">
            <section className="report-ai-result-card report-ai-summary"><h4>要約</h4><p>{result.result.summary || '要約はありません。'}</p></section>
            <section className="report-ai-result-card report-ai-issues"><h4>問題点</h4>
              {result.result.issues.length ? <ul>{result.result.issues.map((issue, index) => <li key={`${index}-${issue}`}>{issue}</li>)}</ul> : <p>問題点は見つかりませんでした。</p>}
            </section>
            <section className="report-ai-result-card report-ai-suggestions"><h4>改善提案</h4>
              {result.result.improvement_suggestions.length ? <ul>{result.result.improvement_suggestions.map((suggestion, index) => <li key={`${index}-${suggestion}`}>{suggestion}</li>)}</ul> : <p>改善提案はありません。</p>}
            </section>
          </div>
        </div>
      ) : (
        <p className="report-ai-state">保存済みの履歴は表示せず、この作業報告の内容をその場で分析します。</p>
      )}
    </section>
  );
}
