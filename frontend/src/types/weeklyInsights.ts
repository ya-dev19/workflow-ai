export type InsightPriority = 'high' | 'medium' | 'low';

export interface WeeklyInsightsPeriod {
  start_date: string;
  end_date: string;
  timezone: 'Asia/Tokyo';
}

export interface WeeklyImprovementPriority {
  priority: InsightPriority;
  title: string;
  reason: string;
  suggestion: string;
}

export interface WeeklyInsightsResult {
  period: WeeklyInsightsPeriod;
  analyzed_report_count: number;
  report_count_limited: boolean;
  weekly_summary: string;
  problem_trends: string[];
  recurring_issues: string[];
  bottlenecks: string[];
  improvement_priorities: WeeklyImprovementPriority[];
  overall_suggestions: string[];
}

export interface WeeklyInsightsResponse {
  data: WeeklyInsightsResult;
}

export interface DemoWeeklyInsightsRequest {
  reports: Array<{
    content: string;
    work_date: string;
    task_title: string | null;
  }>;
  tasks: Array<{
    title: string;
    description: string | null;
    status: 'pending' | 'in_progress' | 'completed';
    priority: 'low' | 'medium' | 'high';
    due_date: string | null;
  }>;
}
