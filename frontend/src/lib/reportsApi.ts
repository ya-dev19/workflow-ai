import { fetchTasks } from './tasksApi';
import type { Task } from '../types/task';
import type { DemoReportAiAnalysis, DemoReportAiAnalysisResponse, ReportAiResult, ReportAiResultResponse, ReportAiResultsResponse, WorkReport, WorkReportInput, WorkReportListResponse, WorkReportResponse } from '../types/report';

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const response = await fetch(path, {
    ...init,
    headers: {
      Accept: 'application/json',
      ...(init?.body ? { 'Content-Type': 'application/json' } : {}),
      ...init?.headers,
    },
  });

  if (!response.ok) {
    let message = `作業報告APIでエラーが発生しました（HTTP ${response.status}）。`;
    try {
      const body: unknown = await response.json();
      if (typeof body === 'object' && body !== null && 'message' in body && typeof body.message === 'string') {
        message = body.message;
      }
      if (typeof body === 'object' && body !== null && 'errors' in body && typeof body.errors === 'object' && body.errors !== null) {
        const firstError = Object.values(body.errors).flat().find((value): value is string => typeof value === 'string');
        if (firstError) message = firstError;
      }
    } catch {
      // Keep the HTTP status message when the server does not return JSON.
    }
    throw new Error(message);
  }

  if (response.status === 204) return undefined as T;
  return response.json() as Promise<T>;
}

export async function fetchReports(signal?: AbortSignal): Promise<WorkReport[]> {
  const response = await request<WorkReportListResponse>('/api/reports', { signal });
  return response.data;
}

export async function fetchReport(reportId: number): Promise<WorkReport> {
  const response = await request<WorkReportResponse>(`/api/reports/${reportId}`);
  return response.data;
}

export async function fetchReportTaskOptions(): Promise<Task[]> {
  return fetchTasks({ status: '', priority: '' });
}

export async function createReport(input: WorkReportInput): Promise<WorkReport> {
  const response = await request<WorkReportResponse>('/api/reports', {
    method: 'POST',
    body: JSON.stringify(input),
  });
  return response.data;
}

export async function updateReport(reportId: number, input: WorkReportInput): Promise<WorkReport> {
  const response = await request<WorkReportResponse>(`/api/reports/${reportId}`, {
    method: 'PUT',
    body: JSON.stringify(input),
  });
  return response.data;
}

export async function deleteReport(reportId: number): Promise<void> {
  await request<void>(`/api/reports/${reportId}`, { method: 'DELETE' });
}

export async function fetchReportAiResults(reportId: number, signal?: AbortSignal): Promise<ReportAiResult[]> {
  const response = await request<ReportAiResultsResponse>(`/api/reports/${reportId}/ai-results`, { signal });
  return response.data;
}

export async function analyzeReport(reportId: number): Promise<ReportAiResult> {
  const response = await request<ReportAiResultResponse>(`/api/reports/${reportId}/analyze`, { method: 'POST' });
  return response.data;
}

export async function analyzeDemoReport(input: { content: string; work_date?: string; task_title?: string | null }): Promise<DemoReportAiAnalysis> {
  const response = await request<DemoReportAiAnalysisResponse>('/api/demo/reports/analyze', {
    method: 'POST',
    body: JSON.stringify(input),
  });
  return response.data;
}
