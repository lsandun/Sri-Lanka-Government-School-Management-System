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
    TrashIcon,
    BoltIcon,
    ArrowPathIcon,
    ExclamationTriangleIcon,
    CheckCircleIcon,
    ShieldExclamationIcon,
    GlobeAltIcon,
    SparklesIcon,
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

// Grade-wide generation state
const generatingGrade = ref(false);
const gradeGenResult = ref(null);
const showGradeGenResult = ref(false);

// Delete all state
const deletingAll = ref(false);

// School-wide generation state
const generatingSchool = ref(false);
const schoolGenResult = ref(null);
const showSchoolGenResult = ref(false);

// Auto-fill non-allocated option (default ON per ministry standard)
const autoFillNonAllocated = ref(true);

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
    gradeGenResult.value = null;
    showGradeGenResult.value = false;
};

const onTimetablesCleared = () => {
    // Refresh current timetable if the cleared class was selected
    if (selectedClass.value) {
        loadTimetable();
    }
};

// Grade-wide priority generation
const generateGrade = async () => {
    if (!selectedGrade.value) return;
    const gradeName = selectedGrade.value.name;
    const classCount = selectedGrade.value.classes?.length || 0;

    if (!confirm(`Generate timetables for ALL ${classCount} classes in ${gradeName}?\n\nThis will use the 4-priority algorithm:\n1. Teacher Unavailability (hard constraints)\n2. Basket/Parallel Subjects\n3. Double Periods\n4. Single Periods (CSP + swap)\n\nExisting entries will be kept, only empty slots will be filled.`)) return;

    generatingGrade.value = true;
    gradeGenResult.value = null;
    showGradeGenResult.value = false;

    try {
        const res = await axios.post(route('timetable.auto-generate-grade'), {
            grade_id: selectedGrade.value.id,
            allow_over_allocation: false,
            auto_fill_non_allocated: autoFillNonAllocated.value,
        });
        gradeGenResult.value = res.data;
        showGradeGenResult.value = true;

        // Refresh current class view if one is selected
        if (selectedClass.value) {
            loadTimetable();
        }
    } catch (err) {
        console.error('Grade generation failed', err);
        alert('Generation failed: ' + (err.response?.data?.message || err.message));
    } finally {
        generatingGrade.value = false;
    }
};

// Generate WHOLE SCHOOL timetable (aSc-style)
const generateSchool = async () => {
    const totalClasses = grades.value.reduce((sum, g) => sum + (g.classes?.length || 0), 0);

    if (!confirm(`Generate timetables for the ENTIRE SCHOOL? (${totalClasses} classes across ${grades.value.length} grades)\n\naSc-style algorithm:\n1. Baskets/Parallel subjects placed FIRST across all grades\n2. Double periods for subjects with 4+ periods\n3. Single periods with constraint-tightness ordering\n4. Swap optimization for unresolved conflicts\n\nExisting entries will be kept. Only empty slots will be filled.\n\nThis may take up to 60 seconds.`)) return;

    generatingSchool.value = true;
    schoolGenResult.value = null;
    showSchoolGenResult.value = false;

    try {
        const res = await axios.post(route('timetable.auto-generate-school'), {
            auto_fill_non_allocated: autoFillNonAllocated.value,
        }, { timeout: 120000 });
        schoolGenResult.value = res.data;
        showSchoolGenResult.value = true;

        if (selectedClass.value) {
            loadTimetable();
        }
    } catch (err) {
        console.error('School generation failed', err);
        alert('Generation failed: ' + (err.response?.data?.message || err.message));
    } finally {
        generatingSchool.value = false;
    }
};

// Delete ALL timetables for entire school
const deleteAllTimetables = async () => {
    if (!confirm('WARNING: Delete ALL timetable entries for the ENTIRE SCHOOL?\n\nThis will remove every timetable entry across all grades and classes.\nThis action CANNOT be undone.')) return;
    if (!confirm('Are you absolutely sure? Type-confirm: This will delete everything.')) return;

    deletingAll.value = true;
    try {
        const res = await axios.delete(route('timetable.delete-all'));
        alert(res.data.message);
        // Refresh current view
        if (selectedClass.value) {
            loadTimetable();
        }
    } catch (err) {
        console.error('Delete all failed', err);
        alert('Failed to delete: ' + (err.response?.data?.message || err.message));
    } finally {
        deletingAll.value = false;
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
                    <div class="flex flex-col gap-4">
                        <!-- Row 1: Generate Whole School button -->
                        <div class="flex items-center gap-3">
                            <button
                                @click="generateSchool"
                                :disabled="generatingSchool || !grades.length"
                                class="inline-flex items-center gap-2 px-5 py-2.5 bg-gradient-to-r from-[#1a3a1a] to-[#2d5a2d] text-white rounded-lg text-sm font-bold hover:from-[#143014] hover:to-[#244824] transition-all shadow-md disabled:opacity-50"
                            >
                                <SparklesIcon class="w-5 h-5" :class="{'animate-spin': generatingSchool}" />
                                {{ generatingSchool ? 'Generating Whole School...' : 'Generate Whole School' }}
                            </button>

                            <label class="relative inline-flex items-center cursor-pointer flex-shrink-0">
                                <input type="checkbox" v-model="autoFillNonAllocated" class="sr-only peer">
                                <div class="w-8 h-4 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:bg-green-600"></div>
                                <span class="ml-1.5 text-xs font-bold text-gray-600" title="Auto-fill Non-Allocated periods after generation to reach 40/40 per ministry standard (Gr6-9: 1, Gr10-11: 3, Gr12: 2, Gr13: 4 non-allocated periods)">Fill Non-Allocated</span>
                            </label>

                            <span class="text-xs text-gray-400">aSc-style algorithm: Baskets first, then double periods, then singles with swap optimization</span>
                        </div>

                        <!-- Row 2: Selectors + Grade actions -->
                        <div class="flex flex-col md:flex-row gap-4 items-end">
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

                            <!-- Action Buttons (visible when grade selected) -->
                            <transition enter-active-class="transition ease-out duration-200" enter-from-class="opacity-0 translate-y-2" enter-to-class="opacity-100 translate-y-0">
                                <div v-if="selectedGrade" class="flex items-center gap-3 mb-0.5">
                                    <!-- Generate Grade Button -->
                                    <button
                                        @click="generateGrade"
                                        :disabled="generatingGrade"
                                        class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#2d5a2d] text-white rounded-lg text-xs font-bold hover:bg-[#244824] transition-colors shadow-sm disabled:opacity-50"
                                    >
                                        <BoltIcon class="w-4 h-4" :class="{'animate-pulse': generatingGrade}" />
                                        {{ generatingGrade ? 'Generating...' : `Generate ${selectedGrade.name}` }}
                                    </button>

                                    <!-- Clear Grade Timetables -->
                                    <button
                                        @click="showClearModal = true"
                                        class="inline-flex items-center gap-1 px-3 py-2 text-red-600 hover:text-red-800 text-xs font-bold border border-red-200 rounded-lg hover:bg-red-50 transition-colors"
                                    >
                                        <TrashIcon class="w-3.5 h-3.5" />
                                        Clear Grade
                                    </button>

                                    <!-- Delete ALL School Timetables -->
                                    <button
                                        @click="deleteAllTimetables"
                                        :disabled="deletingAll"
                                        class="inline-flex items-center gap-1 px-3 py-2 text-red-700 hover:text-white text-xs font-bold border border-red-300 rounded-lg hover:bg-red-600 transition-colors disabled:opacity-50"
                                    >
                                        <ShieldExclamationIcon class="w-3.5 h-3.5" />
                                        {{ deletingAll ? 'Deleting...' : 'Delete All School' }}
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
                </div>

                <!-- School-Wide Generation Result Card -->
                <transition enter-active-class="transition ease-out duration-300" enter-from-class="opacity-0 -translate-y-2" enter-to-class="opacity-100 translate-y-0">
                    <div v-if="showSchoolGenResult && schoolGenResult" class="bg-white shadow-sm sm:rounded-lg border border-blue-200 overflow-hidden">
                        <div class="bg-blue-50 px-5 py-3 border-b border-blue-200 flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <SparklesIcon class="w-5 h-5 text-blue-600" />
                                <h3 class="font-bold text-blue-800 text-sm">
                                    Whole School Generation Complete
                                </h3>
                                <span class="text-xs bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full font-bold">
                                    Avg Score: {{ schoolGenResult.average_score }}%
                                </span>
                                <span class="text-xs bg-gray-100 text-gray-600 px-2 py-0.5 rounded-full">
                                    {{ schoolGenResult.total_classes }} classes
                                </span>
                            </div>
                            <button @click="showSchoolGenResult = false" class="text-blue-400 hover:text-blue-600 text-xs font-bold">
                                Dismiss
                            </button>
                        </div>
                        <div class="p-5">
                            <p class="text-sm text-gray-600 mb-3">{{ schoolGenResult.message }}</p>

                            <!-- Non-allocated fill info -->
                            <div v-if="schoolGenResult.non_allocated_filled > 0" class="mb-3 inline-flex items-center gap-2 bg-gray-50 border border-gray-200 rounded-lg px-3 py-2 text-xs text-gray-600">
                                <CheckCircleIcon class="w-4 h-4 text-green-600 flex-shrink-0" />
                                <span>Auto-filled <strong>{{ schoolGenResult.non_allocated_filled }}</strong> Non-Allocated periods to reach 40/40 per ministry standard.</span>
                            </div>

                            <!-- Phase stats -->
                            <div v-if="schoolGenResult.phases" class="flex flex-wrap gap-3 mb-4">
                                <div class="bg-purple-50 rounded-lg px-3 py-1.5 text-xs">
                                    <span class="font-bold text-purple-700">Baskets:</span> {{ schoolGenResult.phases.baskets }} placed
                                </div>
                                <div class="bg-blue-50 rounded-lg px-3 py-1.5 text-xs">
                                    <span class="font-bold text-blue-700">Double Periods:</span> {{ schoolGenResult.phases.double_periods }} placed
                                </div>
                                <div class="bg-green-50 rounded-lg px-3 py-1.5 text-xs">
                                    <span class="font-bold text-green-700">Singles:</span> {{ schoolGenResult.phases.single_periods }} placed
                                </div>
                                <div class="bg-orange-50 rounded-lg px-3 py-1.5 text-xs">
                                    <span class="font-bold text-orange-700">Swaps:</span> {{ schoolGenResult.phases.swap_resolved }} resolved
                                </div>
                            </div>

                            <!-- Per-class results grid -->
                            <div class="grid grid-cols-2 md:grid-cols-5 lg:grid-cols-6 gap-2">
                                <div v-for="(result, className) in schoolGenResult.class_results" :key="className"
                                    class="p-2 rounded-lg border text-center"
                                    :class="result.results?.score >= 80 ? 'bg-green-50 border-green-200' : result.results?.score >= 50 ? 'bg-yellow-50 border-yellow-200' : 'bg-red-50 border-red-200'"
                                >
                                    <div class="font-bold text-xs truncate" :class="result.results?.score >= 80 ? 'text-green-800' : result.results?.score >= 50 ? 'text-yellow-800' : 'text-red-800'">
                                        {{ className }}
                                    </div>
                                    <div v-if="result.results?.score !== undefined" class="text-sm font-bold"
                                        :class="result.results.score >= 80 ? 'text-green-600' : result.results.score >= 50 ? 'text-yellow-600' : 'text-red-600'">
                                        {{ result.results.score }}%
                                    </div>
                                    <div class="text-[10px] text-gray-400">{{ result.results?.total_filled }}/{{ result.results?.total_slots }}</div>
                                </div>
                            </div>

                            <!-- Algorithm explanation -->
                            <details class="mt-4 text-xs text-gray-500">
                                <summary class="cursor-pointer hover:text-gray-700 font-medium">How the aSc-style algorithm works</summary>
                                <div class="mt-2 bg-gray-50 rounded-lg p-4 space-y-2 text-gray-600">
                                    <div class="flex items-start gap-2">
                                        <span class="font-bold text-red-600 w-14 flex-shrink-0">Phase 1</span>
                                        <div><strong>Baskets/Parallel</strong> - Scheduled FIRST across all grades. Common slots found where ALL basket teachers and classes are free. Placed simultaneously for parallel streaming.</div>
                                    </div>
                                    <div class="flex items-start gap-2">
                                        <span class="font-bold text-blue-600 w-14 flex-shrink-0">Phase 2</span>
                                        <div><strong>Double Periods</strong> - Subjects with 4+ periods get consecutive slots. Most constrained teachers processed first.</div>
                                    </div>
                                    <div class="flex items-start gap-2">
                                        <span class="font-bold text-green-600 w-14 flex-shrink-0">Phase 3</span>
                                        <div><strong>Single Periods</strong> - Constraint-tightness ordering across ALL classes. Best slot chosen by soft score (day spread, teacher load). 5-pass greedy with fallback.</div>
                                    </div>
                                    <div class="flex items-start gap-2">
                                        <span class="font-bold text-orange-600 w-14 flex-shrink-0">Phase 4</span>
                                        <div><strong>Swap Optimization</strong> - Unresolved cards: find occupants that CAN move, swap them to free slots, place our subject.</div>
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>
                </transition>

                <!-- Grade Generation Result Card -->
                <transition enter-active-class="transition ease-out duration-300" enter-from-class="opacity-0 -translate-y-2" enter-to-class="opacity-100 translate-y-0">
                    <div v-if="showGradeGenResult && gradeGenResult" class="bg-white shadow-sm sm:rounded-lg border border-green-200 overflow-hidden">
                        <div class="bg-green-50 px-5 py-3 border-b border-green-200 flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <CheckCircleIcon class="w-5 h-5 text-green-600" />
                                <h3 class="font-bold text-green-800 text-sm">
                                    Generation Complete - {{ gradeGenResult.grade }}
                                </h3>
                                <span class="text-xs bg-green-100 text-green-700 px-2 py-0.5 rounded-full font-bold">
                                    Avg Score: {{ gradeGenResult.average_score }}%
                                </span>
                            </div>
                            <button @click="showGradeGenResult = false" class="text-green-400 hover:text-green-600 text-xs font-bold">
                                Dismiss
                            </button>
                        </div>
                        <div class="p-5">
                            <p class="text-sm text-gray-600 mb-3">{{ gradeGenResult.message }}</p>

                            <!-- Non-allocated fill info -->
                            <div v-if="gradeGenResult.non_allocated_filled > 0" class="mb-3 inline-flex items-center gap-2 bg-gray-50 border border-gray-200 rounded-lg px-3 py-2 text-xs text-gray-600">
                                <CheckCircleIcon class="w-4 h-4 text-green-600 flex-shrink-0" />
                                <span>Auto-filled <strong>{{ gradeGenResult.non_allocated_filled }}</strong> Non-Allocated periods to reach 40/40 per ministry standard.</span>
                            </div>

                            <!-- Per-class results -->
                            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                                <div v-for="(result, className) in gradeGenResult.class_results" :key="className"
                                    class="p-3 rounded-lg border text-center"
                                    :class="result.success ? 'bg-green-50 border-green-200' : 'bg-red-50 border-red-200'"
                                >
                                    <div class="font-bold text-sm" :class="result.success ? 'text-green-800' : 'text-red-800'">
                                        {{ className }}
                                    </div>
                                    <div v-if="result.results?.score !== undefined" class="text-lg font-bold mt-1"
                                        :class="result.results.score >= 80 ? 'text-green-600' : result.results.score >= 50 ? 'text-yellow-600' : 'text-red-600'">
                                        {{ result.results.score }}%
                                    </div>
                                    <div v-else class="text-xs text-red-500 mt-1">{{ result.message?.substring(0, 50) }}</div>
                                </div>
                            </div>

                            <!-- Algorithm explanation -->
                            <details class="mt-4 text-xs text-gray-500">
                                <summary class="cursor-pointer hover:text-gray-700 font-medium">How the algorithm works (4 priorities)</summary>
                                <div class="mt-2 bg-gray-50 rounded-lg p-4 space-y-2 text-gray-600">
                                    <div class="flex items-start gap-2">
                                        <span class="font-bold text-red-600 w-5 flex-shrink-0">P1</span>
                                        <div><strong>Teacher Unavailability</strong> - Hard constraints: blocked slots from teacher profiles are pre-loaded and treated as occupied. Teachers are NEVER placed in their blocked slots.</div>
                                    </div>
                                    <div class="flex items-start gap-2">
                                        <span class="font-bold text-purple-600 w-5 flex-shrink-0">P2</span>
                                        <div><strong>Basket/Parallel Subjects</strong> - Scheduled first across all classes in the grade at common slots, ensuring parallel teaching (e.g., all Basket I subjects at the same time).</div>
                                    </div>
                                    <div class="flex items-start gap-2">
                                        <span class="font-bold text-blue-600 w-5 flex-shrink-0">P3</span>
                                        <div><strong>Double Periods</strong> - Subjects needing 4+ periods/week get consecutive slot pairs for deeper learning.</div>
                                    </div>
                                    <div class="flex items-start gap-2">
                                        <span class="font-bold text-green-600 w-5 flex-shrink-0">P4</span>
                                        <div><strong>Single Periods</strong> - Remaining subjects placed using CSP (constraint-tightness ordering), multi-pass greedy fill, swap optimization, and Kempe chain swaps.</div>
                                    </div>
                                </div>
                            </details>
                        </div>
                    </div>
                </transition>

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

                    <!-- Quick generation hint -->
                    <div v-if="selectedGrade" class="mt-6 inline-flex items-center gap-2 bg-green-50 border border-green-200 rounded-lg px-4 py-3 text-sm text-green-700">
                        <BoltIcon class="w-5 h-5 flex-shrink-0" />
                        <span>Or click <strong>"Generate {{ selectedGrade.name }}"</strong> above to auto-generate all classes in this grade at once.</span>
                    </div>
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
