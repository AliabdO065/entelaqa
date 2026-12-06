import type { Component } from 'vue';
export type Locale = 'ar' | 'en';
export type Appearance = 'light' | 'dark';
export type Section =
  'overview' | 'students' | 'groups' | 'schedule' | 'exams' | 'tasks' | 'grades' | 'attendance';
export interface NavItem {
  key: string;
  label: string;
  href: string;
  icon: Component;
}
export interface TableColumn {
  key: string;
  label: string;
  align?: 'start' | 'end';
}
export interface TableRow {
  id: string;
  [key: string]: string | number;
}
export interface Bilingual {
  ar: string;
  en: string;
}
