import type { Task, TaskFilters, TaskInput, TaskListResponse, TaskResponse, TaskStatus } from '../types/task';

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
    let message = `タスクAPIでエラーが発生しました（HTTP ${response.status}）。`;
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

export async function fetchTasks(filters: TaskFilters, signal?: AbortSignal): Promise<Task[]> {
  const query = new URLSearchParams();
  if (filters.status) query.set('status', filters.status);
  if (filters.priority) query.set('priority', filters.priority);
  const suffix = query.size > 0 ? `?${query.toString()}` : '';
  const result = await request<TaskListResponse>(`/api/tasks${suffix}`, { signal });
  return result.data;
}

export async function fetchTask(taskId: number): Promise<Task> {
  const result = await request<TaskResponse>(`/api/tasks/${taskId}`);
  return result.data;
}

export async function createTask(input: TaskInput): Promise<Task> {
  const result = await request<TaskResponse>('/api/tasks', {
    method: 'POST',
    body: JSON.stringify(input),
  });
  return result.data;
}

export async function updateTask(taskId: number, input: TaskInput): Promise<Task> {
  const result = await request<TaskResponse>(`/api/tasks/${taskId}`, {
    method: 'PUT',
    body: JSON.stringify(input),
  });
  return result.data;
}

export async function updateTaskStatus(taskId: number, status: TaskStatus): Promise<Task> {
  const result = await request<TaskResponse>(`/api/tasks/${taskId}/status`, {
    method: 'PATCH',
    body: JSON.stringify({ status }),
  });
  return result.data;
}

export async function deleteTask(taskId: number): Promise<void> {
  await request<void>(`/api/tasks/${taskId}`, { method: 'DELETE' });
}
