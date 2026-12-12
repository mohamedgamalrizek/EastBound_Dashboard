<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import FlowDataTable from '@/components/FlowDataTable.vue';
const E = 'تعديل',
    V = 'عرض',
    H = 'مخفي',
    A = 'تلقائي',
    N = '—';
const S = [
    [
        'Lead & Assignment',
        'Sales Manager',
        'كل الـ leads من المواقع بتظهر الأول للـ Sales Manager من غير صاحب. هو اللي يختار السيلز المسؤول، والسيستم بيقترح التيم حسب لغة الموقع.',
        'بعد التوزيع → يظهر للـ Rep في My Tasks + الجرس، ويبدأ عداد الـ SLA.',
    ],
    [
        'Trip Program — برنامج الرحلة',
        'Sales Rep',
        'يكمّل Trip requirements وفيها سعر الرحلة اللي العميل هيدفعه، والمسافرين (السن، التليفون، الجنسية، الباسبور وصورته)، ويبني البرنامج: فنادق (كل غرفة بفئتها) وأنشطة من الكتالوج أو Custom .',
        'Submit to Sales Manager → يظهر للمدير في Pending Approval + الجرس.',
    ],
    [
        'Manager Approval',
        'Sales Manager',
        'يراجع البرنامج وسعر الرحلة: Approve أو يرجّعه للسيلز بملاحظة.',
        'Approve → يرجع للـ Rep في My Tasks.',
    ],
    [
        'Client Accepted',
        'Sales Rep',
        'يعمل Export للكوتيشن ويبعتها للعميل بنفسه (برّه السيستم)، ويعمل Payment Plan (Down payment / Second / Third batch) ويرفع إثبات التحويل.',
        'رفع الإثبات → يظهر للحسابات في Customer Payments.',
    ],
    [
        'Down Payment Confirmed',
        'Accounting',
        'تراجع التحويل وتدوس ✓ Done (أو Reject فيرجع للـ Rep). ممكن تعمل Done حتى لو الفلوس وصلتلها مباشرة من غير إثبات.',
        'أول دفعة تتأكد → الملف يتحول Sales Order بكود، والعميل يبقى Customer أساسي (WON)، والفايل بيبيّن دفع كام وفاضل كام. ويروح للـ Reservations Queue.',
    ],
    [
        'Booking & Costs — الحجز والتكلفة',
        'Reservation',
        'يحجز كل فندق وخدمة: المورد، والتكلفة اللي هندفعها، ورقم التأكيد، وآخر ميعاد لدفع المورد. هنا بس التسعير الداخلي، والسيلز مالوش علاقة بيه.',
        'كل خدمة تتحجز → تظهر للحسابات في Vendor Bills، والربح = سعر الرحلة − التكاليف.',
    ],
    [
        'Vendor Bills',
        'Accounting',
        'يشوف هيدفع كام ولمين وإمتى (المتأخر بالأحمر)، ويتابع باقي دفعات العميل.',
        '—',
    ],
    [
        'Confirmed Trip',
        'Accounting',
        'لما تاريخ الرحلة يخلص وكل دفعات العميل تتأكد وكل الموردين يتدفعوا → Close.',
        'الفايل يتشال من Sales Orders ويروح لـ Confirmed Trips، وفيه كل التفاصيل: الكوتيشن، حجز الفنادق، الأنشطة، الفواتير.',
    ],
];
const M = [
    ['توزيع الـ Leads على السيلز (صفحة Assign Leads)', N, E, N, N, E],
    [
        'الملفات اللي يشوفها',
        'اللي اتوزّعت عليه بس',
        'كل الـ leads حتى غير الموزّعة',
        'من الـ Sales Order',
        'كل الملفات',
        'الكل',
    ],
    ['بيانات الرحلة (Trip requirements)', 'تعديل قبل الـ Submit', V, V, V, V],
    [
        'المسافرين وأرقامهم وصور الباسبور',
        'تعديل / رفع',
        V,
        'عرض + توثيق الباسبور',
        V,
        V,
    ],
    ['برنامج الرحلة (فنادق وأنشطة)', 'تعديل قبل ما يتبعت للتسعير', V, V, V, V],
    ['سعر الرحلة (اللي العميل بيدفعه)', E, V, V, V, V],
    [
        'فندق / نشاط / برنامج مش في الكتالوج (Custom) ',
        'تعديل / إضافة',
        V,
        'يراجعه ويضيفه للكتالوج',
        V,
        V,
    ],
    ['تكلفة الفنادق والخدمات (اللي بندفعه)', H, H, E, V, V],
    ['الربح والهامش', H, H, V, V, V],
    ['اعتماد الكوتيشن', N, 'اعتماد / رجوع للسيلز', N, N, 'اعتماد'],
    ['خطة الدفع ورفع الإثبات', 'تعديل / رفع', V, H, V, V],
    ['تأكيد استلام الدفعة', N, N, N, 'تأكيد / رفض', V],
    ['إنشاء الـ Sales Order والكود', A, A, A, A, A],
    ['حجز الخدمات وأرقام التأكيد', 'الحالة بس', 'الحالة بس', E, V, V],
    ['ميعاد دفع المورد', H, H, 'يحدده', 'يدفع', V],
    ['قفل الرحلة ونقلها لـ Confirmed Trips', N, N, N, E, V],
    ['كتالوج الفنادق', V, V, E, V, V],
    ['فواتير العملاء (مترقمة تلقائيًا)', H, H, H, E, V],
    ['الموردين (يتضافوا تلقائيًا من الحجز)', H, H, 'إضافة / عرض', E, V],
    ['فواتير الموردين وتقسيمها على دفعات', H, H, H, E, V],
    ['سُلف ومرتجعات الموردين', H, H, H, E, V],
    ['مصروفات الشركة (مرتبات، مشتريات…)', H, H, H, E, V],
    ['Receivables / Payables / التقرير المالي', H, H, H, V, V],
];
const NT = [
    [
        'Lead جديد من الموقع',
        'Sales Manager',
        'Leads (Unassigned) + My Tasks + الجرس',
    ],
    ['المدير يوزّع الـ Lead', 'Sales Rep', 'My Tasks + الجرس + عداد SLA'],
    ['Rep يدوس Submit', 'Sales Manager', 'Pending Approval + الجرس + عداد'],
    [
        'المدير Approve / Request changes',
        'Sales Rep',
        'My Tasks + الجرس + ملاحظة فوق الملف',
    ],
    ['Rep يرفع إثبات دفعة', 'Accounting', 'Customer Payments + الجرس'],
    [
        'الحسابات تأكد أول دفعة',
        'Reservation + Sales Rep',
        'Sales Orders + Reservations Queue + الجرس، والعميل يظهر في Customers (WON)',
    ],
    [
        'Reservation تعمل Booked',
        'Accounting',
        'Vendor Payments (لو الميعاد خلال 14 يوم في الجرس)',
    ],
    ['دفعة عميل قرّب ميعادها', 'Sales Rep', 'My Tasks + الجرس'],
    ['هامش أقل من 15% / مورد متأخر', 'GM', 'لوحة الـ GM'],
    [
        'الرحلة خلصت وكل الفلوس اتدفعت',
        'Accounting',
        'My Tasks → Close → Confirmed Trips',
    ],
];
</script>
<template>
    <div>
        <Head title="Flow & Access Map" />
        <p class="flow-muted">Dashboard / Help / Flow &amp; Access Map</p>
        <h1>Flow &amp; Access Map</h1>
        <div dir="rtl" class="access-map">
            <div class="flow-info">
                كل مستخدم بيدخل بحسابه وبيشوف الشاشات والعمليات المسموحة لدوره.
                الملف واحد طول الرحلة، وكل خطوة بتسلّمه للي بعدها أوتوماتيك.
            </div>
            <div class="step-grid">
                <article v-for="(s, i) in S" :key="s[0]">
                    <span class="step-number">{{ i + 1 }}</span>
                    <h3>{{ s[0] }}</h3>
                    <b>{{ s[1] }}</b>
                    <p>{{ s[2] }}</p>
                    <div class="next">← {{ s[3] }}</div>
                </article>
            </div>
            <section class="flow-card">
                <h2>مين يشوف إيه (Access matrix)</h2>
                <FlowDataTable
                    :headers="[
                        '',
                        'Sales Rep',
                        'Sales Manager',
                        'Reservation',
                        'Accounting',
                        'GM',
                    ]"
                    ><tr v-for="row in M" :key="row[0]">
                        <td><b>{{ row[0] }}</b></td>
                        <td v-for="(c, i) in row.slice(1)" :key="i">
                            <span
                                class="access-pill"
                                :class="
                                    c === E
                                        ? 'edit'
                                        : c === V
                                          ? 'view'
                                          : c === H || c === N
                                            ? 'hidden-access'
                                            : 'auto'
                                "
                                >{{ c }}</span
                            >
                        </td>
                    </tr></FlowDataTable
                >
            </section>
            <section class="flow-card">
                <h2>جزء الـ B2B (شركات السياحة الشريكة)</h2>
                <ol class="flow-body">
                    <li>
                        Sales B2B ينشئ حساب الشركة من B2B Partners ويضيف
                        الباكدجات والأسعار حسب اللغة.
                    </li>
                    <li>
                        الشركة تدخل بحسابها وتشوف الباكدجات وحجوزاتها فقط،
                        وتختار تاريخ الوصول والمسافرين والجنسية.
                    </li>
                    <li>
                        Sales B2B يعتمد الطلب مع تحديد آخر ميعاد للدفع أو يرفضه
                        بسبب واضح.
                    </li>
                    <li>
                        الاعتماد ينشئ فاتورة INV-B2B وتظهر في B2B Collections
                        للحسابات لتأكيد التحصيل.
                    </li>
                    <li>
                        الفواتير تدخل في Customer Invoices وReceivables والتقرير
                        المالي.
                    </li>
                </ol>
            </section>
            <section class="flow-card">
                <h2>كل واحد بيعرف إزاي إن فيه حاجة مستنياه</h2>
                <FlowDataTable :headers="['الحدث', 'يوصل لمين', 'يظهر فين']"
                    ><tr v-for="row in NT" :key="row[0]">
                        <td v-for="(c, i) in row" :key="i">
                            {{
                                c.replaceAll('Vendor Payments', 'Vendor Bills')
                            }}
                        </td>
                    </tr></FlowDataTable
                >
            </section>
        </div>
    </div>
</template>
<style scoped>
.access-map {
    font-family: Cairo, Poppins, sans-serif;
}
.access-map .flow-info {
    margin: 16px 0;
}
.step-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 18px;
}
.step-grid article {
    background: white;
    border: 1px solid #e8eaef;
    border-radius: 12px;
    padding: 18px;
}
.step-number {
    display: grid;
    place-items: center;
    background: #9f1820;
    color: white;
    border-radius: 50%;
    width: 30px;
    height: 30px;
}
.step-grid h3 {
    font-size: 15px;
    font-weight: 700;
    margin: 8px 0 2px;
}
.step-grid b {
    font-size: 12px;
    color: #9f1820;
}
.step-grid p {
    font-size: 13.5px;
    margin-top: 6px;
}
.next {
    background: #f0fdf4;
    color: #166534;
    border-radius: 8px;
    padding: 8px;
    font-size: 12px;
    margin-top: 8px;
}
.access-pill {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
}
.edit {
    background: #dcfce7;
    color: #166534;
}
.view {
    background: #dbeafe;
    color: #1e40af;
}
.hidden-access {
    background: #f1f5f9;
    color: #94a3b8;
}
.auto {
    background: #fef3c7;
    color: #92400e;
}
.access-map ol {
    list-style: decimal inside;
}
@media (max-width: 1100px) {
    .step-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 600px) {
    .step-grid {
        grid-template-columns: 1fr;
    }
}
</style>
