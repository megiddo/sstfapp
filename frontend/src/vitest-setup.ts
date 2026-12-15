import '@testing-library/jest-dom/vitest';
import { vi } from 'vitest';

// Compose dev sets VITE_API_ORIGIN for the live app; tests assert relative URLs.
vi.stubEnv('VITE_API_ORIGIN', '');

vi.mock('$app/navigation', () => ({
  goto: vi.fn(() => Promise.resolve()),
}));

vi.mock('$app/state', () => ({
  page: { url: new URL('http://localhost/') },
}));

