import type { DemoWeeklyReportRequest, WeeklyReportResponse, WeeklyReportResult } from '../types/weeklyReport';

async function readWeeklyReportResponse(response: Response): Promise<WeeklyReportResult> {
  if (!response.ok) {
    let message = `週次レポートAPIでエラーが発生しました（HTTP ${response.status}）。`;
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

  const result = await response.json() as WeeklyReportResponse;
  return result.data;
}

export async function generateWeeklyReport(): Promise<WeeklyReportResult> {
  const response = await fetch('/api/weekly-reports/generate', {
    method: 'POST',
    headers: { Accept: 'application/json' },
  });

  return readWeeklyReportResponse(response);
}

export async function generateDemoWeeklyReport(input: DemoWeeklyReportRequest): Promise<WeeklyReportResult> {
  const response = await fetch('/api/demo/weekly-reports/generate', {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
    },
    body: JSON.stringify(input),
  });

  return readWeeklyReportResponse(response);
}
