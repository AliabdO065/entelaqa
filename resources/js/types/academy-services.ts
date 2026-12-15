import type { Bilingual } from '@/types';
export interface StudentReportRow {
  id: number;
  title: string;
  reported_on: string;
  filename: string;
  size: number;
  archived: boolean;
  student: Bilingual;
  guardian: { name: string | null; mobile: string | null } | null;
  download_url: string;
}
export interface SalaryTeacher {
  id: number;
  name: Bilingual;
}
export type SalaryBasis = 'monthly' | 'session' | 'percentage';
export interface SalarySummary {
  basis: SalaryBasis;
  rate: string;
  units: number;
  basis_amount: string;
  amount: string;
}
export interface SalaryQuote extends SalarySummary {
  quote: string;
  effective_month: string;
  revision: number;
}
export interface SalaryStatement extends SalarySummary {
  paid_on: string;
  voided_at: string | null;
}
