export interface WeeklyReportPeriod {
  start_date: string;
  end_date: string;
  timezone: 'Asia/Tokyo';
}

export interface WeeklyReportTaskStatusCounts {
  pending: number;
  in_progress: number;
  completed: number;
}

export interface WeeklyReportMetrics {
  work_report_count: number;
  linked_report_count: number;
  tasks_created_count: number;
  tasks_due_this_week_count: number;
  current_task_status_counts: WeeklyReportTaskStatusCounts;
}

export interface WeeklyReportResult {
  period: WeeklyReportPeriod;
  metrics: WeeklyReportMetrics;
  report_count_limited: boolean;
  weekly_summary: string;
  accomplishments: string[];
  challenges: string[];
  next_week_focus: string[];
}

export interface WeeklyReportResponse {
  data: WeeklyReportResult;
}

export interface DemoWeeklyReportRequest {
  tasks: Array<{
    title: string;
    description: string | null;
    status: 'pending' | 'in_progress' | 'completed';
    priority: 'low' | 'medium' | 'high';
    due_date: string | null;
    created_at: string;
  }>;
  reports: Array<{
    content: string;
    work_date: string;
    task_title: string | null;
  }>;
}
