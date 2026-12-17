export interface WorkReport {
  id: number;
  content: string;
  work_date: string;
  task_id: number | null;
  task_title: string | null;
  created_at: string;
  updated_at: string;
}

export interface WorkReportInput {
  content: string;
  work_date: string;
  task_id: number | null;
}

export interface WorkReportListResponse {
  data: WorkReport[];
}

export interface WorkReportResponse {
  data: WorkReport;
}

export interface ReportAiResult {
  id: number;
  work_report_id: number;
  summary: string | null;
  issues: string[] | null;
  improvement_suggestions: string[] | null;
  created_at: string;
  updated_at?: string;
}

export interface ReportAiResultsResponse {
  data: ReportAiResult[];
}

export interface ReportAiResultResponse {
  data: ReportAiResult;
}

export interface DemoReportAiAnalysis {
  summary: string;
  issues: string[];
  improvement_suggestions: string[];
}

export interface DemoReportAiAnalysisResponse {
  data: DemoReportAiAnalysis;
}

export interface StoredDemoReportAiAnalysis {
  result: DemoReportAiAnalysis;
  analyzed_at: string;
}
