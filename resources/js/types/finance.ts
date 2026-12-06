import type { Bilingual } from '.';
import type { ServerPage } from './management';
export type FeeKind = 'monthly' | 'session' | 'course';
export type FinanceStatus = 'paid' | 'unpaid' | 'partial' | 'no_due' | 'unconfigured';
export interface FinanceStudent {
  id: number;
  name: Bilingual;
  username: string | null;
  archived: boolean;
  due: string;
  paid: string;
  balance: string;
  status: FinanceStatus;
  plan: {
    id: number;
    kind: FeeKind;
    amount: string;
    label: string | null;
    starts_on: string;
  } | null;
}
export interface FinanceEntry {
  id: number;
  kind: 'receipt' | 'expense';
  amount: string;
  paid_on: string;
  category: string;
  description: string | null;
  voided: boolean;
  void_reason: string | null;
  student: Bilingual | null;
}
export interface FinanceCharge {
  id: number;
  kind: FeeKind;
  due_on: string;
  amount: string;
  paid: string;
  revision: number;
}
export interface FinanceSummary {
  received: string;
  expenses: string;
  net: string;
  due: string;
  paid: string;
  balance: string;
  paid_count: number;
  partial_count: number;
  unpaid_count: number;
}
export interface FinanceData {
  students: ServerPage<FinanceStudent> | null;
  entries: ServerPage<FinanceEntry>;
  categories: { category: string; amount: string }[];
  summary: FinanceSummary;
}
