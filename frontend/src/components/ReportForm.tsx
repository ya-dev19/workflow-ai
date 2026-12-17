import { useState, type FormEvent } from 'react';
import type { Task } from '../types/task';
import type { WorkReport, WorkReportInput } from '../types/report';

interface ReportFormProps {
  report: WorkReport | null;
  tasks: Task[];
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

export function ReportForm({ report, tasks, submitting, error, onCancel, onSubmit }: ReportFormProps) {
  const [workDate, setWorkDate] = useState(report?.work_date ?? todayAsDateInput());
  const [content, setContent] = useState(report?.content ?? '');
  const [taskId, setTaskId] = useState(report?.task_id?.toString() ?? '');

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
        <select value={taskId} onChange={(event) => setTaskId(event.target.value)}>
          <option value="">関連タスクなし</option>
          {tasks.map((task) => <option value={task.id} key={task.id}>{task.title}</option>)}
        </select>
      </label>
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
