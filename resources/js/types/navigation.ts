import type { Component } from 'vue';
export interface NavigationItem {
  key: string;
  label: string;
  href: string;
  icon: Component;
  children?: NavigationItem[];
}
