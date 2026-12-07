import { AppLayout } from '@/layouts/AppLayout';
import { useTrans } from '@/lib/i18n';
import type { CoaGroupSimple, CoaItem, PaginatedResult } from '@/types/master-settings';
import { SingleGroupCoaManager } from '@/components/master/SingleGroupCoaManager';

interface CoaGroupsProps {
  activeTab: string;
  coaGroups: PaginatedResult<CoaGroupSimple>;
  coas: PaginatedResult<CoaItem>;
  allCoaGroups: CoaGroupSimple[];
  filters: {
    search: string;
    search_mapping: string;
    filter_coa_group: string;
  };
}

export default function CoaGroups({ activeTab, coaGroups, coas, allCoaGroups, filters }: CoaGroupsProps) {
  const { t } = useTrans();

  return (
    <AppLayout
      title={t('COA Groups')}
      breadcrumb={[
        { label: t('Master Data') },
        { label: t('COA Groups') },
      ]}
    >
      <SingleGroupCoaManager
        baseUrl="/master-data/coa-groups"
        groupCrudUrl="/master-data/coa-groups"
        mapUrl="/master-data/coa-groups/map"
        pageTitle={t('Master COA Groups')}
        pageSubtitle={t('Kelompokkan kode akun COA ke dalam COA Group untuk pelaporan.')}
        groupLabel="COA Group"
        activeTab={activeTab}
        groups={coaGroups}
        coas={coas}
        allGroups={allCoaGroups}
        getAssignedGroup={(coa) => coa.coa_group}
        groupFilterParam="filter_coa_group"
        payloadGroupIdKey="coa_group_id"
        filters={{
          search: filters.search,
          search_mapping: filters.search_mapping,
          filter_group: filters.filter_coa_group,
        }}
      />
    </AppLayout>
  );
}
