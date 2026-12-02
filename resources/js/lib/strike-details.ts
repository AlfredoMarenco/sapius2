export interface AdminStrikeItem {
    id: number;
    action: string;
    created_at: string | null;
    created_at_formatted: string | null;
    is_structured: boolean;
    summary: string;
    key: string | null;
    code: string | null;
    combo: string | null;
    modifiers: string[];
    event_type: string | null;
    screen: string | null;
    screen_type: string | null;
    course: string | null;
    resource: string | null;
    location_detail: string | null;
    url: string | null;
    points: number | null;
    total_strikes: number | null;
    feedback_mode: boolean;
    grave_block: boolean;
    source: string | null;
    client: string | null;
    os: string | null;
    raw_details: string;
}

export interface StudentStrikeItem {
    id: number;
    action: string;
    created_at: string | null;
    summary: string;
    combo: string | null;
    screen: string | null;
    course: string | null;
    resource: string | null;
    feedback_mode: boolean;
    grave_block: boolean;
}

export function splitComboKeys(combo: string | null | undefined): string[] {
    if (!combo) {
        return [];
    }

    return combo
        .split(/\s+\+\s+/)
        .map((part) => part.trim())
        .filter(Boolean);
}
