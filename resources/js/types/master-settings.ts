import type { PaginatedResult } from './rkap';

export interface WorkPlanItem {
  id: number;
  code: string;
  title: string;
  activities_count?: number;
}

export interface CoaSimple {
  id: number;
  code: string;
  title: string;
  description?: string | null;
}

export interface ActivityItem {
  id: number;
  work_plan_id: number;
  code: string;
  title: string;
  description: string | null;
  work_plan?: { id: number; code: string; title: string } | null;
  coas?: CoaSimple[];
  coas_count?: number;
}

export interface CoaGroupSimple {
  id: number;
  code: string;
  name: string;
  description?: string | null;
  cds_group_id?: number | null;
  report_group_id?: number | null;
  coas_count?: number;
  report_group?: { id: number; code: string; name: string; type: string } | null;
}

export interface CoaCategoryItem {
  id: number;
  key: string;
  label: string;
  group: string;
  color: string;
  sort_order: number;
}

export interface CashflowGroupSimple {
  id: number;
  code: string;
  name: string;
  description?: string | null;
  cds_group_id?: number | null;
  report_group_id?: number | null;
  coas_count?: number;
  report_group?: { id: number; code: string; name: string; type: string } | null;
}

export interface DifferenceGroupSimple {
  id: number;
  code: string;
  name: string;
  description?: string | null;
  coas_count?: number;
}

export interface CoaItem extends CoaSimple {
  coa_group_id: number | null;
  coa_category_id: number | null;
  cashflow_group_id: number | null;
  cf_type: 'CASH IN' | 'CASH OUT' | 'NO CASHFLOW' | null;
  coa_group?: CoaGroupSimple | null;
  coa_category?: CoaCategoryItem | null;
  cashflow_group?: CashflowGroupSimple | null;
  difference_groups?: DifferenceGroupSimple[];
}

export interface ReportGroupItem {
  id: number;
  code: string;
  type: 'PL' | 'BS' | 'CF';
  name: string;
  description: string | null;
  coa_groups_count?: number;
  cashflow_groups_count?: number;
}

export interface CdsGroupItem {
  id: number;
  code: string;
  name: string;
  coa_groups?: CoaGroupSimple[];
  cashflow_groups?: CashflowGroupSimple[];
}

export interface SatuanItem {
  id: number;
  name: string;
  description: string | null;
}

export interface DirectorateItem {
  id: number;
  code: string;
  name: string;
  description: string | null;
  is_active: boolean;
  departments_count?: number;
  users_count?: number;
}

export interface DepartmentItem {
  id: number;
  directorate_id: number;
  code: string;
  name: string;
  description: string | null;
  is_verifier: boolean;
  is_active: boolean;
  directorate?: { id: number; code: string; name: string } | null;
  bureaus_count?: number;
  users_count?: number;
}

export interface BureauItem {
  id: number;
  department_id: number;
  code: string;
  name: string;
  description: string | null;
  is_active: boolean;
  department?: {
    id: number;
    code: string;
    name: string;
    directorate?: { id: number; code: string; name: string } | null;
  } | null;
  users_count?: number;
}

export type { PaginatedResult };
