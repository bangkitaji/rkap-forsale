export interface RkapSubmissionSummaryRow {
  id: number;
  rkap_period_id?: number;
  period_title: string;
  period_year: number;
  bureau_name: string;
  bureau_code: string;
  department_name: string;
  directorate_name: string;
  unit_code?: string;
  unit_name?: string;
  unit_chain?: Array<{ id: number; code: string; name: string; level_name: string; depth: number }>;
  creator_name: string;
  status: string;
  status_label: string;
  status_color: string;
  total_budget: number;
  current_version: number;
  prev_total_budget?: number | null;
  prev_period_title?: string | null;
  can_edit?: boolean;
  can_review?: boolean;
  updated_at: string | null;
}

export interface PaginatedResult<T> {
  data: T[];
  current_page: number;
  last_page: number;
  total: number;
  from: number | null;
  to: number | null;
}

export interface OrgOption {
  id: number;
  code: string;
  name: string;
}

export interface ActivityFileItem {
  id: number | null;
  file_name: string;
  original_name: string;
  file_path: string;
  file_type: string;
  file_size: number;
}

export interface BudgetItemFormState {
  id: number | null;
  coa_id: number | null;
  is_coa_locked: boolean;
  locked_coa_id: number | null;
  account_code: string;
  description: string;
  coa_group_name: string;
  cashflow_group_name: string;
  cashflow_group_code: string;
  difference_group_name: string;
  difference_group_id: number | null;
  unit: string;
  quantity: number;
  unit_2: string;
  quantity_2: number | null;
  unit_price: number;
  remarks: string;
  monthly_distribution: Record<number, number>;
  distribution_months: number[];
  cash_out_distribution: Record<number, number>;
  cash_out_months: number[];
  realization_distribution: Record<number, number>;
  realization_months: number[];
  flow_direction: 'IN' | 'OUT';
  is_gain: boolean;
}

export interface ActivityBlockFormState {
  id: number | null;
  _uid: string;
  activity_id: number | null;
  is_transfer_locked: boolean;
  description: string;
  output_target: string;
  unit: string;
  quantity: number;
  sort_order: number;
  approval_status: string;
  revision_notes: string;
  is_past_period_payment: boolean;
  past_period_id: number | null;
  uploaded_files: ActivityFileItem[];
  files_to_delete: number[];
  budget_items: BudgetItemFormState[];
}

export interface WorkPlanCardFormState {
  work_plan_id: number | null;
  _uid: string;
  activities: ActivityBlockFormState[];
}

export interface CoaOptionItem {
  id: number;
  code: string;
  title: string;
  coa_group_name: string;
  cashflow_group_name: string;
  cashflow_group_code: string;
  difference_groups: Array<{ id: number; name: string }>;
  is_revenue: boolean;
  is_past: boolean;
  is_forex: boolean;
}

export interface WorkPlanOptionItem {
  id: number;
  code: string;
  title: string;
  activities: Array<{
    id: number;
    work_plan_id: number;
    code: string;
    title: string;
    mapped_coa_ids: number[];
  }>;
}
