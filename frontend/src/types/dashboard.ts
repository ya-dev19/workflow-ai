export type TaskStatus = 'pending' | 'in_progress' | 'completed';
export type TaskPriority = 'low' | 'medium' | 'high';
export type DashboardLoadState = 'loading' | 'error' | 'success';

export type JsonValue = string | number | boolean | null | JsonValue[] | { [key: string]: JsonValue };

export interface DashboardStatistics {
  total_tasks: number;
  in_progress: number;
  completed: number;
  overdue: number;
}

export interface DashboardTask {
  title: string;
  description: string | null;
  due_date: string | null;
  status: TaskStatus;
  priority: TaskPriority;
}

export interface WorkReport {
  title: string;
  content: string;
  work_date: string;
  task_title: string | null;
}

export interface DashboardAIInsight {
  summary: string | null;
  issues: JsonValue | null;
  improvement_suggestions: JsonValue | null;
}

export interface DashboardResponse {
  statistics: DashboardStatistics;
  recent_tasks: DashboardTask[];
  recent_work_reports: WorkReport[];
  ai_insights: DashboardAIInsight[];
}
