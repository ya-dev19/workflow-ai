import { Icon } from './Icon';
import type { DashboardAIInsight, DashboardLoadState, JsonValue } from '../types/dashboard';

interface AIInsightsProps {
  insights: DashboardAIInsight[];
  loadState: DashboardLoadState;
}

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
  if (loadState === 'loading') return 'AI分析結果を読み込み中です…';
  if (loadState === 'error') return 'AI分析結果を読み込めませんでした。';
  return 'AI分析結果はまだありません。';
}

export function AIInsights({ insights, loadState }: AIInsightsProps) {
  const insightCount = insights.length;

  return (
    <section className="insights-panel" id="ai-insights">
      <div className="insights-header">
        <div className="insights-title-wrap"><span className="insights-mark"><Icon name="sparkle" size={19} /></span><div><div className="eyebrow">WORKFLOW AI <span>•</span> 今週の動向</div><h2>小さな工夫で、仕事をもっとスムーズに。</h2></div></div>
        <button className="insight-menu" type="button" aria-label="AI分析のその他の操作"><Icon name="more" size={18} /></button>
      </div>
      <p className="insights-intro">業務の停滞につながっていることと、改善のヒントをまとめました。</p>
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
      <div className="insights-footer"><span><i /> {insightCount}件のAI分析結果</span><a href="#ai-insights">分析結果を詳しく見る <Icon name="arrow" size={14} /></a></div>
    </section>
  );
}
