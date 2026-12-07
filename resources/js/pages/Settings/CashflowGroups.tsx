import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import type { CashflowGroupSimple, CoaItem, PaginatedResult } from '@/types/master-settings';
import { SingleGroupCoaManager } from '@/components/master/SingleGroupCoaManager';

interface CashflowGroupsProps {
  activeTab: string;
  cashflowGroups: PaginatedResult<CashflowGroupSimple>;
  coas: PaginatedResult<CoaItem>;
  allCashflowGroups: CashflowGroupSimple[];
  filters: {
    search: string;
    search_mapping: string;
    filter_cashflow_group: string;
  };
}

export default function CashflowGroups({
  activeTab,
  cashflowGroups,
  coas,
  allCashflowGroups,
  filters,
}: CashflowGroupsProps) {
  const { t } = useTrans();

  return (
    <AppLayout
      title={t('Cashflow Groups')}
      breadcrumb={[
        { label: t('Pengaturan') },
        { label: t('Cashflow Groups') },
      ]}
    >
      <SingleGroupCoaManager
        baseUrl="/settings/cashflow-groups"
        groupCrudUrl="/settings/cashflow-groups"
        mapUrl="/settings/cashflow-groups/map"
        pageTitle={t('Master Group Cashflow')}
        pageSubtitle={t('Kelola kelompok arus kas dan pemetaan COA terhadap Group Cashflow.')}
        groupLabel="Cashflow Group"
        activeTab={activeTab}
        groups={cashflowGroups}
        coas={coas}
        allGroups={allCashflowGroups}
        getAssignedGroup={(coa) => coa.cashflow_group}
        groupFilterParam="filter_cashflow_group"
        payloadGroupIdKey="cashflow_group_id"
        filters={{
          search: filters.search,
          search_mapping: filters.search_mapping,
          filter_group: filters.filter_cashflow_group,
        }}
      />
    </AppLayout>
  );
}
