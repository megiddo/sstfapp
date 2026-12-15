import { fireEvent, render, screen } from '@testing-library/svelte';
import { describe, expect, it, vi } from 'vitest';
import ExportPlanSheet from './ExportPlanSheet.svelte';

describe('ExportPlanSheet', () => {
  it('offers JSON, CSV, and Markdown for the named schedule', async () => {
    const onSelect = vi.fn();
    const onCancel = vi.fn();
    render(ExportPlanSheet, {
      props: { scheduleName: 'Hypertrophy', onSelect, onCancel },
    });
    expect(screen.getByRole('dialog', { name: 'Export plan' })).toBeInTheDocument();
    expect(
      screen.getByText('Download “Hypertrophy” as a shareable plan. No logs or account data.'),
    ).toBeInTheDocument();

    await fireEvent.click(screen.getByRole('button', { name: 'JSON' }));
    expect(onSelect).toHaveBeenCalledWith('json');
    await fireEvent.click(screen.getByRole('button', { name: 'CSV' }));
    expect(onSelect).toHaveBeenCalledWith('csv');
    await fireEvent.click(screen.getByRole('button', { name: 'Markdown' }));
    expect(onSelect).toHaveBeenCalledWith('markdown');
    expect(onSelect).toHaveBeenCalledTimes(3);
    expect(onCancel).not.toHaveBeenCalled();
  });

  it('cancels from the Cancel button and the backdrop', async () => {
    const onSelect = vi.fn();
    const onCancel = vi.fn();
    render(ExportPlanSheet, {
      props: { scheduleName: 'Cut', onSelect, onCancel },
    });
    await fireEvent.click(screen.getByRole('button', { name: 'Cancel' }));
    expect(onCancel).toHaveBeenCalledTimes(1);
    await fireEvent.click(screen.getByRole('button', { name: 'Dismiss' }));
    expect(onCancel).toHaveBeenCalledTimes(2);
    expect(onSelect).not.toHaveBeenCalled();
  });
});
