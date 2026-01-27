<script setup>
import { onMounted, ref, computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { ArrowDownTrayIcon } from '@heroicons/vue/24/outline';

const props = defineProps({
    timeSlots: Array,
    weekDays: Array,
    classes: Array,
    subjectCategories: Object,
    meta: Object
});

const termName = ref('පළමු වාරය 2026');

onMounted(() => {
    if (props.meta?.title) {
        document.title = props.meta.title.replace(/[^a-zA-Z0-9-_]/g, '_');
    }
});

const handlePrint = () => {
    window.print();
};

const getSlotContent = (cls, dayId, slotId) => {
    if (!cls.grid || !cls.grid[dayId]) return null;
    return cls.grid[dayId][slotId] || null;
};

const formatClassTitle = (cls) => {
    if (!cls || !cls.grade) return 'Unknown Class';
    let gradeDisplay = cls.grade.name;
    if (!gradeDisplay.toLowerCase().startsWith('grade')) {
        gradeDisplay = `Grade ${gradeDisplay}`;
    }
    let className = cls.name;
    const gradeNum = cls.grade.name.replace(/\D/g, '');
    if (gradeNum && className.startsWith(gradeNum)) {
        let cleanName = className.substring(gradeNum.length);
        cleanName = cleanName.replace(/^[-_\s]+/, '');
        if (cleanName.trim().length > 0) {
            className = cleanName;
        }
    }
    return `${gradeDisplay} - ${className}`;
};

// Get category color class based on category
const getCategoryBg = (category) => {
    const map = {
        'core': 'bg-yellow-50',
        'basket_1': 'bg-purple-50',
        'basket_2': 'bg-pink-50',
        'basket_3': 'bg-cyan-50',
    };
    return map[category] || '';
};

const getCategoryBorder = (category) => {
    const map = {
        'basket_1': 'border-l-purple-400',
        'basket_2': 'border-l-pink-400',
        'basket_3': 'border-l-cyan-400',
    };
    return map[category] || '';
};
</script>

<template>
    <Head :title="meta?.title || 'Timetable'" />

    <!-- Action Bar (Hidden when Printing) -->
    <div class="no-print fixed top-0 left-0 right-0 bg-gray-900 border-b border-gray-700 p-3 z-50 shadow-md flex justify-between items-center h-16">
        <div class="flex items-center gap-4">
            <span class="text-white font-bold text-sm tracking-wide">Print View</span>
            <div class="h-6 w-px bg-gray-700"></div>
            <div class="flex flex-col">
                 <label class="text-[9px] uppercase font-bold text-gray-500 tracking-wider">Term Label</label>
                 <input
                    type="text"
                    v-model="termName"
                    class="bg-gray-800 border border-gray-600 rounded px-2 py-0.5 text-xs text-white focus:ring-1 focus:ring-green-500 outline-none w-48"
                />
            </div>
        </div>
        <div class="flex items-center gap-3">
            <div class="text-right mr-2 hidden sm:block">
               <p class="text-[10px] text-gray-400 italic">Target: <strong>Save as PDF</strong></p>
            </div>
            <button
                @click="handlePrint"
                class="bg-red-600 hover:bg-red-500 text-white px-4 py-1.5 rounded shadow text-sm font-bold flex items-center gap-2"
            >
                <ArrowDownTrayIcon class="w-4 h-4" />
                <span>Print / PDF</span>
            </button>
        </div>
    </div>

    <!-- Spacer -->
    <div class="h-16 no-print"></div>

    <!-- Report Canvas -->
    <div class="print-layout w-full bg-white text-black font-sans">
        <div v-for="(cls, index) in classes" :key="cls.id" class="class-container relative flex flex-col box-border w-full h-screen">

            <!-- Header -->
            <div class="mb-2 border-b-2 border-black pb-1 flex justify-between items-end w-full">
                <div>
                    <h1 class="text-2xl font-black uppercase tracking-tight leading-none mb-1">
                        {{ formatClassTitle(cls) }}
                    </h1>
                    <p class="text-sm font-bold text-gray-600 uppercase tracking-widest pl-0.5">
                        {{ new Date().getFullYear() }} | {{ termName }}
                    </p>
                </div>
                <div class="text-right">
                    <h2 class="text-sm font-bold uppercase text-gray-800 tracking-wide">අම්පාර රාජගලතැන්න මහ විද්‍යාලය</h2>
                    <p class="text-[10px] text-gray-500 font-mono mt-0">Generated: {{ meta.generated_at }}</p>
                </div>
            </div>

            <!-- Timetable Grid -->
            <div class="flex-1 w-full">
                <table class="w-full border-collapse border border-black text-xs table-fixed h-full">
                    <thead>
                        <tr class="h-8">
                            <th class="border border-black bg-gray-100 w-[60px] text-center font-bold uppercase text-[10px] text-gray-800">කාලය</th>
                            <th v-for="day in weekDays" :key="day.id" class="border border-black bg-gray-100 text-center font-black uppercase text-gray-900 text-xs">
                                {{ day.name }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="slot in timeSlots" :key="slot.id">
                            <!-- Full Width Slots (Assembly/Break) -->
                            <template v-if="slot.is_assembly || slot.is_break">
                                <td :colspan="1 + weekDays.length" class="border border-black py-0.5 px-2 text-center bg-gray-200 h-6">
                                    <div class="flex items-center justify-center gap-3">
                                        <span class="font-black uppercase tracking-[0.2em] text-gray-800 text-[10px]">
                                            {{ slot.label || (slot.is_assembly ? 'ASSEMBLY' : 'INTERVAL') }}
                                        </span>
                                        <span class="font-mono text-[9px] text-gray-600 font-bold bg-white px-1.5 rounded border border-gray-400">
                                            {{ slot.start_time.slice(0,5) }} - {{ slot.end_time.slice(0,5) }}
                                        </span>
                                    </div>
                                </td>
                            </template>

                            <!-- Normal Slots -->
                            <template v-else>
                                <td class="border border-black p-0.5 text-center font-semibold bg-gray-50 align-middle w-[60px]">
                                    <div class="text-[10px] font-bold leading-none">{{ slot.start_time.slice(0,5) }}</div>
                                    <div class="text-[8px] text-gray-400 leading-none my-0.5">|</div>
                                    <div class="text-[10px] text-gray-500 leading-none">{{ slot.end_time.slice(0,5) }}</div>
                                </td>

                                <td v-for="day in weekDays" :key="day.id"
                                    class="border border-black p-0.5 text-center align-middle h-auto"
                                    :class="{
                                        'border-l-2': getSlotContent(cls, day.id, slot.id)?.subject_category?.startsWith('basket_'),
                                        [getCategoryBorder(getSlotContent(cls, day.id, slot.id)?.subject_category)]: getSlotContent(cls, day.id, slot.id)?.subject_category?.startsWith('basket_')
                                    }"
                                >
                                    <div v-if="getSlotContent(cls, day.id, slot.id)" class="flex flex-col justify-center w-full h-full min-h-[50px]">
                                        <!-- Category label for basket subjects -->
                                        <span v-if="getSlotContent(cls, day.id, slot.id).subject_category_label && getSlotContent(cls, day.id, slot.id).subject_category !== 'core'"
                                              class="text-[7px] font-bold text-gray-400 uppercase tracking-wider leading-none mb-0.5">
                                            {{ getSlotContent(cls, day.id, slot.id).subject_category_label }}
                                        </span>
                                        <span class="font-black text-xs leading-tight uppercase mb-0.5 tracking-tight">
                                            {{ getSlotContent(cls, day.id, slot.id).subject }}
                                        </span>
                                        <span class="text-[9px] font-bold text-gray-600 uppercase tracking-wide truncate px-1">
                                            {{ getSlotContent(cls, day.id, slot.id).teacher }}
                                        </span>
                                    </div>
                                    <div v-else class="h-full w-full flex items-center justify-center min-h-[50px]">
                                         <div class="w-4 h-px bg-gray-100"></div>
                                    </div>
                                </td>
                            </template>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Subject Category Legend -->
            <div v-if="subjectCategories" class="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-[8px] text-gray-600 border-t border-gray-300 pt-1">
                <template v-for="(subjects, label) in subjectCategories" :key="label">
                    <span class="font-bold">{{ label }}:</span>
                    <span v-for="(sub, si) in subjects" :key="sub.code" class="ml-0.5">
                        {{ sub.name }}<span v-if="si < subjects.length - 1">,</span>
                    </span>
                    <span class="mx-1">|</span>
                </template>
            </div>

            <!-- Footer -->
            <div class="mt-2 pt-2 border-t-2 border-black flex justify-between items-end text-xs font-bold">
                <div class="flex flex-col gap-6 w-48">
                    <div class="border-b border-black border-dashed pb-0.5"></div>
                    <div class="uppercase text-[9px] tracking-[0.1em] text-gray-500">පන්ති භාර ගුරුතුමා</div>
                </div>
                <div class="flex flex-col gap-6 w-48 text-right">
                    <div class="border-b border-black border-dashed pb-0.5"></div>
                    <div class="uppercase text-[9px] tracking-[0.1em] text-gray-500">විදුහල්පති</div>
                </div>
            </div>

        </div>
    </div>
</template>

<style scoped>
@media print {
    @page {
        size: A4 landscape;
        margin: 4mm;
    }

    html, body, #app {
        height: auto !important;
        overflow: visible !important;
        margin: 0;
        padding: 0;
    }

    body {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        background: white;
        zoom: 90%;
    }

    .no-print { display: none !important; }

    .print-layout {
        width: 100% !important;
        height: auto !important;
        overflow: visible !important;
        display: block !important;
    }

    .class-container {
        break-after: page;
        page-break-after: always;
        min-height: 100vh;
        width: 100% !important;
        padding: 0 !important;
        display: block;
        position: relative;
    }

    .class-container:last-child {
        break-after: auto;
        page-break-after: auto;
    }

    table {
        width: 100% !important;
        border-collapse: collapse;
        table-layout: fixed;
    }
}
</style>
