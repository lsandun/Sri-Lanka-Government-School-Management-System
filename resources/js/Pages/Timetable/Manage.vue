<script setup>
import { ref, onMounted, computed } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TimetableBuilder from '@/Components/Timetable/TimetableBuilder.vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';

import { 
    CalendarIcon, 
    AcademicCapIcon, 
    BuildingLibraryIcon,
    TrashIcon
} from '@heroicons/vue/24/outline';
import ClearTimetableModal from '@/Components/Timetable/ClearTimetableModal.vue';

const props = defineProps({
    auth: Object
});

// State for 2-Step Selection
const grades = ref([]);
const selectedGrade = ref(null);
const selectedClass = ref(null);
const loadingData = ref(true);

// Data to pass to Builder
const timetableData = ref(null);
const loadingTimetable = ref(false);

// Modal State
const showClearModal = ref(false);

const breadcrumbs = computed(() => {
    let crumbs = [{ name: 'Timetable', href: '#' }];
    if (selectedGrade.value) crumbs.push({ name: selectedGrade.value.name, href: '#' });
    if (selectedClass.value) crumbs.push({ name: selectedClass.value.name, href: '#' });
    return crumbs;
});

// 1. Fetch System Data (Grades Hierarchy)
onMounted(async () => {
    try {
        const res = await axios.get(route('timetable.page-data'));
        grades.value = res.data.grades;
    } catch (err) {
        console.error("Failed to load system data", err);
    } finally {
        loadingData.value = false;
    }
});

// 2. Fetch Timetable Data when Class is Selected
const loadTimetable = async () => {
    if (!selectedClass.value) return;
    
    loadingTimetable.value = true;
    try {
        // We use the JSON API endpoint getTimetable
        const res = await axios.get(route('timetable.class'), {
            params: { class_id: selectedClass.value.id }
        });
        timetableData.value = res.data; 
    } catch (err) {
        console.error("Failed to load timetable", err);
        alert("Failed to load timetable.");
    } finally {
        loadingTimetable.value = false;
    }
};

const handleClassChange = () => {
    // Reset data if class changes
    timetableData.value = null;
    loadTimetable();
};

const handleGradeChange = () => {
    selectedClass.value = null;
    timetableData.value = null;
};

const onTimetablesCleared = () => {
    // Refresh current timetable if the cleared class was selected
    if (selectedClass.value) {
        loadTimetable();
    }
};
</script>

<template>
    <Head title="Timetable" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center gap-2 text-white">
                <CalendarIcon class="w-6 h-6" />
                <h2 class="font-semibold text-xl leading-tight">
                    Timetable Manager
                </h2>
            </div>
        </template>

        <div class="py-6">
            <div class="max-w-[98%] mx-auto sm:px-4 lg:px-6 space-y-6">
                
                <!-- 1. Selection Card -->
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg border-t-4 border-[#2d5a2d] p-6">
                    <div class="flex flex-col md:flex-row gap-6 items-end">
                        
                        <!-- Grade Selector -->
                        <div class="w-full md:w-64">
                            <label class="block text-sm font-medium text-gray-700 mb-1">Select Grade</label>
                            <div class="relative">
                                <select 
                                    v-model="selectedGrade" 
                                    @change="handleGradeChange"
                                    class="block w-full rounded-lg border-0 py-2.5 pl-3 pr-10 text-gray-900 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-[#2d5a2d] sm:text-sm sm:leading-6"
                                >
                                    <option :value="null" disabled>Choose a Grade...</option>
                                    <option v-for="grade in grades" :key="grade.id" :value="grade">
                                        {{ grade.name }}
                                    </option>
                                </select>
                            </div>
                        </div>

                        <!-- Class Selector (Only visible if Grade selected) -->
                        <transition enter-active-class="transition ease-out duration-200" enter-from-class="opacity-0 translate-y-2" enter-to-class="opacity-100 translate-y-0">
                            <div v-if="selectedGrade" class="w-full md:w-64">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Select Class</label>
                                <select 
                                    v-model="selectedClass" 
                                    @change="handleClassChange"
                                    class="block w-full rounded-lg border-0 py-2.5 pl-3 pr-10 text-gray-900 ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-[#2d5a2d] sm:text-sm sm:leading-6"
                                >
                                    <option :value="null" disabled>Choose a Class...</option>
                                    <option v-for="cls in selectedGrade.classes" :key="cls.id" :value="cls">
                                        {{ cls.name }}
                                    </option>
                                </select>
                            </div>
                        </transition>
                        
                        <!-- Bulk Clear Button (Visible if Grade selected) -->
                        <transition enter-active-class="transition ease-out duration-200" enter-from-class="opacity-0 translate-y-2" enter-to-class="opacity-100 translate-y-0">
                             <div v-if="selectedGrade" class="mb-0.5">
                                <button 
                                    @click="showClearModal = true"
                                    class="text-red-600 hover:text-red-800 text-xs font-bold underline decoration-dotted underline-offset-4 flex items-center"
                                >
                                    <TrashIcon class="w-4 h-4 mr-1" />
                                    Clear Timetables
                                </button>
                             </div>
                        </transition>

                        <div class="flex-1"></div>
                        
                        <!-- Breadcrumbs / Status -->
                        <div class="text-sm text-gray-500 font-medium">
                            <span v-if="loadingTimetable" class="flex items-center text-[#2d5a2d]">
                                <svg class="animate-spin -ml-1 mr-2 h-4 w-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                Loading Timetable...
                            </span>
                            <span v-else-if="selectedClass && timetableData" class="flex items-center text-green-700">
                                <AcademicCapIcon class="w-4 h-4 mr-1"/>
                                Editing: {{ selectedGrade.name }} - {{ selectedClass.name }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- 2. Builder Area -->
                <div v-if="timetableData && selectedClass">
                     <TimetableBuilder
                        :data="timetableData"
                        :class-id="selectedClass.id"
                        :grade-id="selectedGrade?.id"
                        :grade-level="selectedGrade?.level || timetableData?.grade_level"
                        :class-name="selectedClass.name"
                        :grade-name="selectedGrade?.name"
                        @refresh="loadTimetable"
                     />
                </div>

                <!-- 3. Zero State -->
                <div v-else-if="!loadingData" class="bg-gray-50 border-2 border-dashed border-gray-200 rounded-xl p-12 text-center">
                    <BuildingLibraryIcon class="mx-auto h-12 w-12 text-gray-300" />
                    <h3 class="mt-2 text-sm font-semibold text-gray-900">No Class Selected</h3>
                    <p class="mt-1 text-sm text-gray-500">Select a grade and class above to start managing the timetable.</p>
                </div>
            </div>
            
            <!-- Bulk Clear Modal -->
            <ClearTimetableModal 
                :show="showClearModal" 
                :grade="selectedGrade" 
                @close="showClearModal = false"
                @cleared="onTimetablesCleared"
            />
        </div>
    </AuthenticatedLayout>
</template>
