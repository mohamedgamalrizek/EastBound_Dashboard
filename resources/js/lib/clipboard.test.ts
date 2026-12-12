import { afterEach, expect, it, vi } from 'vitest';
import { copyText } from './clipboard';

afterEach(() => vi.unstubAllGlobals());

it('copies the exact current value through the secure clipboard', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    vi.stubGlobal('navigator', { clipboard: { writeText } });
    expect(await copyText('new-key')).toBe(true);
    expect(writeText).toHaveBeenCalledWith('new-key');
});

it.each([false, true])(
    'falls back when clipboard is missing or denied (%s)',
    async (denied) => {
        vi.stubGlobal(
            'navigator',
            denied
                ? {
                      clipboard: {
                          writeText: vi
                              .fn()
                              .mockRejectedValue(new Error('denied')),
                      },
                  }
                : {},
        );
        const input = {
            value: '',
            readOnly: false,
            style: { cssText: '' },
            focus: vi.fn(),
            select: vi.fn(),
            setSelectionRange: vi.fn(),
            remove: vi.fn(),
        };
        vi.stubGlobal('HTMLElement', class {});
        const execCommand = vi.fn().mockReturnValue(true);
        vi.stubGlobal('document', {
            activeElement: null,
            createElement: () => input,
            body: { appendChild: vi.fn() },
            execCommand,
        });
        expect(await copyText('rotated-key')).toBe(true);
        expect(input.value).toBe('rotated-key');
        expect(execCommand).toHaveBeenCalledWith('copy');
        expect(input.remove).toHaveBeenCalled();
    },
);

it('reports blocked copying without claiming success', async () => {
    vi.stubGlobal('navigator', {});
    vi.stubGlobal('HTMLElement', class {});
    const remove = vi.fn();
    vi.stubGlobal('document', {
        activeElement: null,
        createElement: () => ({
            style: {},
            focus() {},
            select() {},
            setSelectionRange() {},
            remove,
        }),
        body: { appendChild() {} },
        execCommand: () => false,
    });
    expect(await copyText('key')).toBe(false);
    expect(remove).toHaveBeenCalled();
});
