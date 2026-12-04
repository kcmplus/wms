export const catalogs = {
  warehouses: { name: '仓库', columns: ['code','name','timezone','active','full_address'] },
  zones: { name: '库区', columns: ['warehouse_id','code','name','zone_type','active'] },
  locations: { name: '货位', columns: ['warehouse_id','zone_id','code','location_type','purpose','active'] },
  skus: { name: '商品', columns: ['owner_id','sku_code','name','barcode','base_unit_code','product_form','active'] },
  customers: { name: '货主', columns: ['code','name','owner_type','active','full_address'] },
};
export type Kind = keyof typeof catalogs;
export type Value = string | number | boolean | null;
export type Values = Record<string, Value>;
export type MasterRow = Values & { id: number; revision: number; active: boolean };
export interface Field {
  label: string; type: 'text' | 'reference' | 'select' | 'switch' | 'number' | 'textarea';
  rules: string; fixed?: boolean; default?: Value; source?: string; options?: Record<string,string>;
}
export interface RefOption { id: number; name: string; code: string; active: boolean; warehouse_id?: number }
export interface Schema { fields: Record<string,Field>; filters: string[]; options: Record<string,RefOption[]> }
export const sections: Record<string,string> = {
  timezone: '区域设置', currency:'区域设置', unit_system:'区域设置',
  default_receiving_mode:'作业配置', receiving_location_id:'作业配置', shipping_location_id:'作业配置',
  country:'地址信息', region:'地址信息', city:'地址信息', district:'地址信息', address:'地址信息', address2:'地址信息', postal_code:'地址信息',
  contact_name:'联系信息', contact_phone:'联系信息', contact_email:'联系信息',
  mix_sku:'混放与电池策略', mix_lot:'混放与电池策略', mix_quality:'混放与电池策略', allow_battery:'混放与电池策略',
  putaway_sequence:'作业辅助', pick_sequence:'作业辅助', rack_row:'结构辅助', rack_column:'结构辅助', rack_level:'结构辅助',
  fit_small:'适配配置', fit_large:'适配配置', fit_irregular:'适配配置', lot_policy:'适配配置',
  product_form:'形态与属性', has_battery:'形态与属性', sn_tracked:'追溯配置', lot_tracked:'追溯配置', expiry_tracked:'追溯配置',
  shelf_life_days:'追溯配置',receipt_days:'追溯配置',near_expiry_days:'追溯配置',expired_days:'追溯配置',
  gross_weight:'尺重信息',net_weight:'尺重信息',length_cm:'尺重信息',width_cm:'尺重信息',height_cm:'尺重信息',
};
