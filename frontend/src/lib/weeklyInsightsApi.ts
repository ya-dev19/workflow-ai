import type { DemoWeeklyInsightsRequest, WeeklyInsightsResponse, WeeklyInsightsResult } from '../types/weeklyInsights';

async function readWeeklyInsightsResponse(response: Response): Promise<WeeklyInsightsResult> {
  if (!response.ok) {
    let message = `週次AI分析APIでエラーが発生しました（HTTP ${response.status}）。`;
    try {
      const body: unknown = await response.json();
      if (typeof body === 'object' && body !== null && 'message' in body && typeof body.message === 'string') {
        message = body.message;
      }
    } catch {
      // JSON以外の応答ではHTTPステータスに基づくメッセージを表示します。
    }
    throw new Error(message);
  }

  const result = await response.json() as WeeklyInsightsResponse;
  return result.data;
}

export async function analyzeWeeklyInsights(): Promise<WeeklyInsightsResult> {
  const response = await fetch('/api/insights/weekly', {
    method: 'POST',
    headers: { Accept: 'application/json' },
  });

  return readWeeklyInsightsResponse(response);
}

export async function analyzeDemoWeeklyInsights(input: DemoWeeklyInsightsRequest): Promise<WeeklyInsightsResult> {
  const response = await fetch('/api/demo/insights/weekly', {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
    },
    body: JSON.stringify(input),
  });

  return readWeeklyInsightsResponse(response);
}
