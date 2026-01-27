<script setup>
import { onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { PrinterIcon } from '@heroicons/vue/24/outline'; // Using outline icon for button

const props = defineProps({
    timeSlots: Array,
    weekDays: Array,
    classes: Array, // Each has { id, name, grade: {name}, grid: { day_id: { slot_id: { subject, teacher } } } }
    meta: Object // { title, mode, generated_at }
});

const termName = ref('1st Term 2026'); // Editable state

onMounted(() => {
    // 1. Dynamic Title for PDF Filename
    if (props.meta?.title) {
        // Sanitize for filename usage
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
</script>

<template>
    <Head :title="meta?.title || 'Timetable'" />

    <!-- 1. Top Control Bar (Hidden when Printing) -->
    <div class="no-print fixed top-0 left-0 right-0 bg-gray-900 text-white p-4 flex justify-between items-center z-50 shadow-lg">
        <div class="flex items-center gap-4">
            <h1 class="text-lg font-bold text-gray-200">🖨️ Print Preview</h1>
            <div class="h-6 w-px bg-gray-700"></div>
            <div class="flex items-center gap-2">
                <label class="text-sm text-gray-400">Term Label:</label>
                <input 
                    type="text" 
                    v-model="termName"
                    class="bg-gray-800 border border-gray-700 rounded px-2 py-1 text-sm text-white focus:ring-1 focus:ring-indigo-500 outline-none w-48"
                />
            </div>
        </div>
        <button 
            @click="handlePrint"
            class="bg-indigo-600 hover:bg-indigo-500 text-white px-4 py-2 rounded-md shadow-sm text-sm font-bold flex items-center gap-2 transition-colors"
        >
            <PrinterIcon class="w-5 h-5" />
            Download PDF / Print
        </button>
    </div>

    <!-- Spacer for fixed header -->
    <div class="h-20 no-print"></div>

    <div class="print-layout bg-white text-black font-sans">
        <div v-for="(cls, index) in classes" :key="cls.id" class="class-container relative min-h-screen flex flex-col p-8 box-border">
            
            <!-- Header -->
            <div class="mb-6 border-b-2 border-black pb-4 flex justify-between items-end">
                <div>
                    <!-- 2. Clean Heading Logic -->
                    <h1 class="text-4xl font-black uppercase tracking-tight mb-2">
                        Grade {{ cls.grade?.name }} <span class="text-gray-400 px-2">-</span> {{ cls.name }}
                    </h1>
                    <!-- 3. Dynamic Term Name -->
                    <p class="text-lg font-bold text-gray-600 uppercase tracking-widest pl-1">
                        Academic Year {{ new Date().getFullYear() }} | {{ termName }}
                    </p>
                </div>
                <div class="text-right">
                    <h2 class="text-xl font-bold uppercase text-gray-800">School Management System</h2>
                    <p class="text-xs text-gray-500 font-mono mt-1">Generated: {{ meta.generated_at }}</p>
                </div>
            </div>

            <!-- Timetable Grid -->
            <div class="flex-1">
                <table class="w-full border-collapse border border-black text-sm table-fixed">
                    <thead>
                        <tr>
                            <th class="border border-black bg-gray-100 p-2 w-20 text-center font-bold uppercase text-xs">Time</th>
                            <th v-for="day in weekDays" :key="day.id" class="border border-black bg-gray-100 p-2 text-center font-bold uppercase">
                                {{ day.name }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="slot in timeSlots" :key="slot.id">
                            
                            <!-- Full Width Slots (Assembly/Break) - Distinct Styling -->
                            <template v-if="slot.is_assembly || slot.is_break">
                                <td :colspan="1 + weekDays.length" class="border border-black p-3 text-center font-black uppercase tracking-[0.2em] bg-gray-200 text-gray-700">
                                    {{ slot.label || (slot.is_assembly ? 'ASSEMBLY' : 'INTERVAL') }} 
                                    <span class="ml-2 font-normal text-xs text-gray-600 font-mono">({{ slot.start_time.slice(0,5) }} - {{ slot.end_time.slice(0,5) }})</span>
                                </td>
                            </template>

                            <!-- Normal Slots -->
                            <template v-else>
                                <!-- Time Column -->
                                <td class="border border-black p-1 text-center font-semibold bg-gray-50 align-middle">
                                    <div class="text-xs">{{ slot.start_time.slice(0,5) }}</div>
                                    <div class="text-[10px] text-gray-400 leading-none my-0.5">▼</div>
                                    <div class="text-xs">{{ slot.end_time.slice(0,5) }}</div>
                                </td>

                                <!-- Day Columns -->
                                <td v-for="day in weekDays" :key="day.id" class="border border-black p-1 text-center align-middle h-20"> <!-- Increased height -->
                                    <div v-if="getSlotContent(cls, day.id, slot.id)" class="flex flex-col h-full justify-center">
                                        <span class="font-bold text-lg leading-tight uppercase mb-1">
                                            {{ getSlotContent(cls, day.id, slot.id).subject }}
                                        </span>
                                        <span class="text-[11px] font-medium text-gray-600 uppercase">
                                            {{ getSlotContent(cls, day.id, slot.id).teacher }}
                                        </span>
                                    </div>
                                    <div v-else class="text-gray-200 text-lg font-bold select-none opacity-20">-</div>
                                </td>
                            </template>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Footer -->
            <div class="mt-8 pt-8 border-t-2 border-black flex justify-between items-end text-sm font-bold">
                <div class="flex flex-col gap-10 w-64">
                    <div class="border-b border-black border-dashed pb-1"></div>
                    <div class="uppercase text-xs tracking-wider text-gray-500">Class Teacher Signature</div>
                </div>
                <div class="flex flex-col gap-10 w-64 text-right">
                    <div class="border-b border-black border-dashed pb-1"></div>
                    <div class="uppercase text-xs tracking-wider text-gray-500">Principal Signature</div>
                </div>
            </div>

        </div>
    </div>
</template>

<style scoped>
@media print {
    @page { 
        size: A4 landscape; 
        margin: 5mm; /* Narrower print margin */
    }
    
    body {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        background: white;
    }

    /* Hide Control Bar */
    .no-print {
        display: none !important;
    }

    .print-layout {
        background: white;
    }

    .class-container {
        break-after: page;
        page-break-after: always;
        height: 100vh; /* Force full height usage per page */
        width: 100vw;
        padding: 10mm; /* Internal padding for content */
    }

    .class-container:last-child {
        break-after: auto;
        page-break-after: auto;
    }
}
</style>
