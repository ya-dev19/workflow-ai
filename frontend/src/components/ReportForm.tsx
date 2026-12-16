import { useEffect, useState, type FormEvent } from 'react';
import { fetchReportTaskOptions } from '../lib/reportsApi';
import type { Task } from '../types/task';
import type { WorkReport, WorkReportInput } from '../types/report';

interface ReportFormProps {
  report: WorkReport | null;
  submitting: boolean;
  error: string | null;
  onCancel: () => void;
  onSubmit: (input: WorkReportInput) => void;
}

function todayAsDateInput(): string {
  const today = new Date();
  const localDate = new Date(today.getTime() - today.getTimezoneOffset() * 60_000);
  return localDate.toISOString().slice(0, 10);
}

export function ReportForm({ report, submitting, error, onCancel, onSubmit }: ReportFormProps) {
  const [workDate, setWorkDate] = useState(report?.work_date ?? todayAsDateInput());
  const [content, setContent] = useState(report?.content ?? '');
  const [taskId, setTaskId] = useState(report?.task_id?.toString() ?? '');
  const [tasks, setTasks] = useState<Task[]>([]);
  const [tasksLoading, setTasksLoading] = useState(true);
  const [tasksError, setTasksError] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    fetchReportTaskOptions()
      .then((result) => {
        if (active) setTasks(result);
      })
      .catch(() => {
        if (active) setTasksError('タスク候補を読み込めませんでした。関連タスクなしで登録できます。');
      })
      .finally(() => {
        if (active) setTasksLoading(false);
      });

    return () => {
      active = false;
    };
  }, []);

  function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    onSubmit({
      content: content.trim(),
      work_date: workDate,
      task_id: taskId ? Number(taskId) : null,
    });
  }

  return (
    <form className="task-form report-form" onSubmit={handleSubmit}>
      {error && <p className="task-form-error" role="alert">{error}</p>}
      <label className="task-field">
        <span>作業日 <i>必須</i></span>
        <input type="date" required value={workDate} onChange={(event) => setWorkDate(event.target.value)} />
      </label>
      <label className="task-field">
        <span>関連タスク <small>任意</small></span>
        <select value={taskId} onChange={(event) => setTaskId(event.target.value)} disabled={tasksLoading}>
          <option value="">関連タスクなし</option>
          {tasks.map((task) => <option value={task.id} key={task.id}>{task.title}</option>)}
        </select>
      </label>
      {tasksLoading && <p className="report-task-hint" role="status">タスク候補を読み込み中です…</p>}
      {tasksError && <p className="report-task-hint report-task-error" role="status">{tasksError}</p>}
      <label className="task-field task-field-wide">
        <span>作業内容 <i>必須</i></span>
        <textarea autoFocus required rows={7} value={content} onChange={(event) => setContent(event.target.value)} placeholder="今日行った作業や進捗、気づいたことを入力してください。" />
      </label>
      <div className="task-form-actions">
        <button className="secondary-button" type="button" onClick={onCancel} disabled={submitting}>キャンセル</button>
        <button className="primary-button" type="submit" disabled={submitting}>{submitting ? '保存中…' : report ? '変更を保存' : '作業報告を登録'}</button>
      </div>
    </form>
  );
}
