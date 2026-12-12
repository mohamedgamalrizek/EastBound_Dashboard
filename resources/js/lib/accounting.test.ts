import { describe, expect, it } from 'vitest';
import { aging, ledger, invoiceStatus, type FinanceTrip } from './accounting';

describe('accounting balances', () => {
    it('ages amounts at the exact due-date and 30/60-day boundaries', () => {
        expect(
            aging(
                [
                    { due: '2026-12-09', amount_cents: 100 },
                    { due: '2026-11-09', amount_cents: 200 },
                    { due: '2026-11-08', amount_cents: 300 },
                    { due: '2026-10-09', amount_cents: 400 },
                ],
                '2026-12-09',
            ),
        ).toEqual([100, 200, 300, 400]);
    });
    it('counts only confirmed receipts and distinguishes overdue unpaid balances', () => {
        const t = {
            price_cents: 10000,
            payments: [
                { amount_cents: 10000, status: 'uploaded', due: '2026-12-08' },
            ],
        } as FinanceTrip;
        expect(invoiceStatus(t, '2026-12-09')).toBe('Overdue');
        t.payments[0].status = 'confirmed';
        expect(invoiceStatus(t, '2026-12-09')).toBe('Paid');
    });
    it('builds vendor statements including installments advances and refunds without losing cents', () => {
        const v = {
            id: 1,
            name: 'Hotel',
            type: 'Hotel',
            country: 'Egypt',
            contact: '',
        };
        const t = {
            id: 1,
            name: 'Client',
            order_code: 'SO-1',
            invoice_date: '2026-12-01',
            program: [
                {
                    status: 'booked',
                    vendor: 'Hotel',
                    name: 'Room',
                    cost_cents: 10001,
                    bill_code: 'BILL-1',
                    booked_at: '2026-12-01',
                    installments: [
                        {
                            amount_cents: 3001,
                            paid: true,
                            paid_at: '2026-12-02',
                            due: '2026-12-02',
                        },
                        { amount_cents: 7000, paid: false, due: '2026-12-20' },
                    ],
                },
            ],
        } as FinanceTrip;
        const L = ledger(
            v,
            [t],
            [
                {
                    id: 1,
                    vendor_id: 1,
                    type: 'Advance paid to vendor',
                    amount_cents: 8000,
                    date: '2026-12-03',
                    note: '',
                },
                {
                    id: 2,
                    vendor_id: 1,
                    type: 'Refund received from vendor',
                    amount_cents: 500,
                    date: '2026-12-04',
                    note: '',
                },
            ],
        );
        expect(L.balance).toBe(-500);
        expect(L.entries.map((e) => e.balance)).toEqual([
            10001, 7000, -1000, -500,
        ]);
        expect(L.trips).toBe(1);
    });
});
