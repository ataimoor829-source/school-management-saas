export type Role = 'super_admin' | 'owner' | 'clerk' | 'teacher';

export interface SharedProps {
    [key: string]: unknown;
    app: { name: string };
    school: {
        slug: string;
        name: string;
        name_ur: string | null;
        campus_name: string | null;
        logo_url: string | null;
        challan_grouping: 'family' | 'student';
    } | null;
    auth: {
        user: { id: number; name: string; email: string | null; role: Role; role_label: string } | null;
        can: Partial<Record<'manage_fees' | 'manage_students' | 'cancel_challans' | 'void_payments' | 'take_attendance' | 'manage_staff' | 'manage_exams' | 'enter_marks' | 'manage_cash' | 'manage_payroll' | 'manage_data', boolean>>;
    };
    flash: { success: string | null; error: string | null };
    errors: Record<string, string>;
}

export interface Paginated<T> {
    data: T[];
    links: { first: string | null; last: string | null; prev: string | null; next: string | null };
    meta: {
        current_page: number;
        last_page: number;
        from: number | null;
        to: number | null;
        total: number;
        per_page: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
}

export type ChallanStatus = 'unpaid' | 'partial' | 'paid' | 'overdue' | 'carried_forward' | 'cancelled';
export type PaymentMethod = 'cash' | 'bank_deposit' | 'bank_transfer' | 'jazzcash' | 'easypaisa' | 'cheque';

export interface Student {
    id: number;
    admission_no: string;
    roll_no: string | null;
    name: string;
    name_ur: string | null;
    gender: 'male' | 'female';
    date_of_birth: string | null;
    b_form_no: string | null;
    family_id: number;
    school_class_id: number;
    section_id: number | null;
    transport_route_id: number | null;
    admission_date: string;
    status: 'active' | 'left' | 'graduated' | 'struck_off';
    left_on: string | null;
    leaving_reason: string | null;
    tuition_fee_override: number | null;
    blood_group: string | null;
    previous_school: string | null;
    notes: string | null;
    class_name?: string | null;
    section_name?: string | null;
    route_name?: string | null;
    family?: { id: number; family_code: string; father_name: string; primary_whatsapp_number: string };
}

export interface Family {
    id: number;
    family_code: string;
    father_name: string;
    father_name_ur: string | null;
    father_cnic: string | null;
    father_cnic_display: string;
    father_occupation: string | null;
    mother_name: string | null;
    guardian_name: string | null;
    guardian_relation: string | null;
    primary_whatsapp_number: string;
    phone_display: string;
    secondary_phone: string | null;
    address: string | null;
    area: string | null;
    preferred_language: 'en' | 'ur';
    notes: string | null;
    is_active: boolean;
    outstanding?: number;
    advance?: number;
    active_students_count?: number;
    students?: Student[];
}

export interface ChallanItem {
    id: number;
    line_type: 'charge' | 'discount' | 'arrears' | 'late_fee' | 'adjustment';
    description: string;
    description_ur: string | null;
    amount: number;
    student_id: number | null;
    student_name: string | null;
}

export interface Challan {
    id: number;
    challan_no: string;
    type: 'monthly' | 'admission' | 'ad_hoc' | 'opening_balance';
    status: ChallanStatus;
    billing_month: string | null;
    issue_date: string;
    due_date: string;
    valid_until: string | null;
    current_charges: number;
    discount_amount: number;
    arrears_amount: number;
    late_fee_amount: number;
    total_amount: number;
    paid_amount: number;
    balance: number;
    carried_forward_amount: number;
    print_count: number;
    paid_at: string | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
    family?: { id: number; family_code: string; father_name: string; primary_whatsapp_number: string };
    student?: { id: number; name: string } | null;
    items?: ChallanItem[];
    payments?: { id: number; receipt_no: string; paid_on: string; method: PaymentMethod; amount: number; voided: boolean }[];
    carried_from?: { id: number; challan_no: string; amount: number }[];
    carried_forward_to?: { id: number; challan_no: string } | null;
}

export interface Payment {
    id: number;
    receipt_no: string;
    amount: number;
    allocated_amount: number;
    unallocated_amount: number;
    method: PaymentMethod;
    reference_no: string | null;
    paid_on: string;
    received_at: string | null;
    payer_name: string | null;
    notes: string | null;
    voided_at: string | null;
    void_reason: string | null;
    receipt_sent_at: string | null;
    received_by?: string | null;
    family?: { id: number; family_code: string; father_name: string; primary_whatsapp_number: string };
    allocations?: { challan_id: number; challan_no: string; billing_month: string | null; amount: number }[];
}

export interface Batch {
    id: number;
    billing_month: string;
    scope: 'school' | 'class' | 'section' | 'family';
    scope_label: string;
    issue_date: string;
    due_date: string;
    status: 'pending' | 'processing' | 'completed' | 'failed';
    expected_count: number;
    generated_count: number;
    skipped_count: number;
    failed_count: number;
    total_amount: number;
    progress: number;
    error: string | null;
    created_by?: string | null;
    created_at: string | null;
}

export interface ClassOption {
    id: number;
    name: string;
    sections: { id: number; name: string }[];
}

declare module '@inertiajs/core' {
    interface PageProps extends SharedProps {}
}
