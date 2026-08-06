export interface ListViewColumn {
    key: string;
    label: string;
    group: string;
}

export interface ListViewOption {
    id: number;
    title: string;
    listing_key: string;
    visibility: 'private' | 'dealer' | 'selected';
    is_system: boolean;
    is_default: boolean;
    is_owner: boolean;
    owner_name: string | null;
    can_edit: boolean;
    can_delete: boolean;
}

export interface ListViewConfig {
    listing_key: string;
    listing_label: string;
    selected_view_id: number;
    selected_columns: ListViewColumn[];
    views: ListViewOption[];
    preference_url: string;
    manage_url: string;
}

export interface ManagedListView extends ListViewOption {
    columns: string[];
    shared_user_ids: number[];
    update_url: string;
    delete_url: string;
}

export interface ManagedListing {
    key: string;
    label: string;
    columns: ListViewColumn[];
    views: ManagedListView[];
}
