export interface PeriodItem {
  id: number;
  title: string;
  year: number;
  status: string;
}

export interface KpiStats {
  total_budget: number;
  total_realization: number;
  total_projection: number;
  absorption_rate: number;
  outlook_rate: number;
  variance?: number;
}

export interface OrgComparisonPoint {
  label: string;
  budget: number;
  realization: number;
  projection: number;
}

export interface CoaBreakdownPoint {
  label: string;
  total: number;
}

export interface AnnualComparisonPoint {
  year: number;
  label: string;
  income_budget: number;
  income_realization: number;
  income_projection: number;
  expense_budget: number;
  expense_realization: number;
  expense_projection: number;
}

export interface PlLineItem {
  id: number | string;
  key: string;
  label: string;
  color: string;
  budget: number;
  realization: number;
  projection: number;
}

export interface PlGroup {
  label: string;
  items: PlLineItem[];
  budget_subtotal: number;
  realization_subtotal: number;
  projection_subtotal: number;
}

export interface PlSummaryEntry {
  label: string;
  budget: number;
  realization: number;
  projection: number;
}

export type PlSummaryMap = Record<
  | 'revenue'
  | 'direct_cost'
  | 'gross_profit'
  | 'indirect_cost'
  | 'operating_profit'
  | 'other_income'
  | 'other_expense'
  | 'net_profit'
  | 'ebitda',
  PlSummaryEntry
>;

export interface PlMonthlyItem {
  id: number | string;
  key: string;
  label: string;
  color: string;
  budget: Record<number, number>;
  realization: Record<number, number>;
  projection: Record<number, number>;
}

export interface PlMonthlyGroup {
  label: string;
  items: PlMonthlyItem[];
  budget_subtotal: Record<number, number>;
  realization_subtotal: Record<number, number>;
  projection_subtotal: Record<number, number>;
}

export interface PlSummaryMonthlyEntry {
  label: string;
  budget: Record<number, number>;
  realization: Record<number, number>;
  projection: Record<number, number>;
}

export interface DrilldownRow {
  submission_id?: number;
  rkap_work_plan_id?: number;
  coa_code: string;
  coa_title: string;
  program_code: string | null;
  program_name: string | null;
  activity_code?: string | null;
  activity_title?: string | null;
  directorate_code: string | null;
  department_code: string | null;
  bureau_code: string | null;
  budget: number | string;
  realization: number | string;
  projection: number | string;
}

export interface DirectorateItem {
  id: number;
  code: string;
  name: string;
}

export interface DepartmentItem {
  id: number;
  code: string;
  name: string;
  directorate_id?: number;
}
