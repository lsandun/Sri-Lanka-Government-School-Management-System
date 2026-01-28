<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { ref, onMounted, watch } from 'vue';
import axios from 'axios';
import QuickAssignModal from '@/Components/Allocations/QuickAssignModal.vue';
import { 
    PlusIcon, 
    XMarkIcon, 
    ArrowPathIcon, 
    FunnelIcon,
    TableCellsIcon,
    PrinterIcon,
    TrashIcon,
    PencilSquareIcon
} from '@heroicons/vue/24/outline';

const props = defineProps({
    auth: Object
});

// State
const grades = ref([]);
const selectedGradeId = ref('');
const matrixData = ref(null);
const loading = ref(false);
const pageLoading = ref(true);

// Modal State
const showModal = ref(false);
const modalData = ref({});

// Helper to remove duplicates and clean names
const cleanGrades = (rawGrades) => {
    const seen = new Set();
    return rawGrades.filter(g => {
        const duplicate = seen.has(g.id);
        seen.add(g.id);
        return !duplicate;
    });
};

const getGradeName = (grade) => {
    // If name is just a number like "10", return "Grade 10"
    // If name is "Grade 10", return "Grade 10"
    return grade.name.toLowerCase().startsWith('grade') ? grade.name : `Grade ${grade.name}`;
};

// Fetch initial dropdown data
const fetchPageData = async () => {
    try {
        const response = await axios.get(route('allocations.page-data'));
        grades.value = cleanGrades(response.data.data.grades);
        
        if (grades.value.length > 0) {
            selectedGradeId.value = grades.value[0].id;
        }
    } catch (error) {
        console.error("Error loading page data", error);
    } finally {
        pageLoading.value = false;
    }
};

// Fetch matrix grid data
const fetchMatrix = async () => {
    if (!selectedGradeId.value) return;
    
    loading.value = true;
    try {
        const response = await axios.get(route('allocations.matrix'), {
            params: { grade_id: selectedGradeId.value }
        });
        matrixData.value = response.data.data;
    } catch (error) {
        console.error("Error loading matrix", error);
    } finally {
        loading.value = false;
    }
};

onMounted(() => {
    fetchPageData();
});

watch(selectedGradeId, () => {
    fetchMatrix();
});

// Modal Logic
const openAssignModal = (classId, className, subjectId, subjectName, currentTeacher) => {
    modalData.value = {
        classId,
        className,
        subjectId,
        subjectName,
        currentTeacher
    };
    showModal.value = true;
};

const handleAssigned = () => {
    fetchMatrix(); 
};

// Assignments
const removeAssignment = async (classId, subjectId) => {
    if (!confirm('Are you sure you want to remove this teacher assignment?')) return;
    try {
        await axios.delete(route('allocations.assignment'), {
            data: { class_id: classId, subject_id: subjectId }
        });
        fetchMatrix(); 
    } catch (error) {
        console.error("Failed to remove assignment", error);
        alert("Failed to remove assignment");
    }
};

// --- Class Management --- //

const addClass = async () => {
    const name = prompt("Enter new Class Name (e.g. 10-E):");
    if (!name) return;

    try {
        await axios.post(route('allocations.class.store'), {
            grade_id: selectedGradeId.value,
            name: name
        });
        fetchMatrix(); // Refresh to see new class
    } catch (error) {
        console.error("Failed to add class", error);
        alert("Failed to add class. Ensure name is unique.");
    }
};

const deleteClass = async (classId) => {
    if (!confirm("Are you sure you want to DELETE this class? All assignments will be lost.")) return;
    
    try {
        await axios.delete(route('allocations.class.delete', classId));
        fetchMatrix();
    } catch (error) {
        console.error("Failed to delete class", error);
        alert("Failed to delete class.");
    }
};

const renameClass = async (cls) => {
    const newName = prompt("Rename Class:", cls.name);
    if (!newName || newName === cls.name) return;

    try {
        await axios.put(route('allocations.class.update', cls.id), {
            name: newName
        });
        fetchMatrix();
    } catch (error) {
        console.error("Failed to rename class", error);
        alert("Failed to rename class.");
    }
};

const autoAssign = async () => {
    if (!confirm("Auto-assign teachers to ALL empty slots for this Grade? This may take a moment.")) return;
    
    loading.value = true;
    try {
        const res = await axios.post(route('allocations.auto-assign-grade'), {
            grade_id: selectedGradeId.value
        });
        alert(res.data.message);
        fetchMatrix();
    } catch (error) {
        console.error("Auto assign failed", error);
        alert("Failed to auto-assign.");
    } finally {
        loading.value = false;
    }
};

const clearGrade = async () => {
    if (!confirm("⚠️ ARE YOU SURE? \n\nThis will DELETE ALL assignments for the current Grade. \nThis action cannot be undone.")) return;

    loading.value = true;
    try {
        const res = await axios.post(route('allocations.clear-grade'), {
            grade_id: selectedGradeId.value
        });
        alert(res.data.message);
        fetchMatrix();
    } catch (error) {
        console.error("Clear failed", error);
        alert("Failed to clear grade.");
    } finally {
        loading.value = false;
    }
};



const addSubject = async () => {
    const name = prompt("Enter Subject Name (e.g. Civics):");
    if (!name) return;

    loading.value = true;
    try {
        const res = await axios.post(route('allocations.add-subject'), {
            subject_name: name,
            grade_id: selectedGradeId.value
        });
        alert(res.data.message);
        fetchMatrix(); // Refresh to show new subject
    } catch (error) {
        console.error("Add subject failed", error);
        alert("Failed to add subject.");
    } finally {
        loading.value = false;
    }
};

const removeSubject = async (subjectId, subjectName) => {
    if (!confirm(`Remove "${subjectName}" from this Grade?\n\nThis will also delete:\n- All teacher allocations for this subject\n- All timetable entries for this subject\n\nThis action cannot be undone.`)) return;

    loading.value = true;
    try {
        const res = await axios.delete(route('allocations.remove-subject'), {
            data: {
                subject_id: subjectId,
                grade_id: selectedGradeId.value
            }
        });
        alert(res.data.message);
        fetchMatrix(); // Refresh to remove subject
    } catch (error) {
        console.error("Remove subject failed", error);
        alert("Failed to remove subject.");
    } finally {
        loading.value = false;
    }
};

const printMatrix = () => {
    window.print();
};

</script>

<template>
    <Head title="Subject Allocation Matrix" />

    <AuthenticatedLayout>
        
        <!-- Header Section (Hidden on Print) -->
        <template #header>
            <div class="print:hidden flex flex-col md:flex-row justify-between items-center gap-4">
                
                <!-- Title -->
                <div class="flex items-center space-x-3">
                     <div class="bg-green-100 p-2 rounded-lg">
                        <TableCellsIcon class="h-6 w-6 text-green-700" />
                     </div>
                     <div>
                        <h2 class="font-bold text-xl text-gray-800 leading-tight">Subject Matrix</h2>
                        <p class="text-xs text-gray-500">Manage teacher allocations</p>
                     </div>
                </div>

                <!-- Controls -->
                <div v-if="!pageLoading" class="flex flex-wrap items-center gap-3">
                    
                    <!-- Grade Dropdown -->
                    <div class="relative group">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                            <FunnelIcon class="h-4 w-4 text-gray-400 group-focus-within:text-green-600" aria-hidden="true" />
                        </div>
                        <select 
                            v-model="selectedGradeId" 
                            class="appearance-none pl-10 pr-10 py-2 border-gray-300 rounded-lg shadow-sm text-sm font-medium text-gray-700 bg-white focus:outline-none focus:ring-2 focus:ring-green-500 focus:border-green-500 transition-all cursor-pointer min-w-[180px]"
                        >
                            <option value="" disabled>Select a Grade</option>
                            <option v-for="grade in grades" :key="grade.id" :value="grade.id">
                                {{ getGradeName(grade) }}
                            </option>
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-2">
                             <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </div>
                    </div>

                    <div class="h-8 w-px bg-gray-200 mx-1 hidden md:block"></div>

                    <!-- Print Button -->
                    <button @click="printMatrix" class="p-2 text-gray-500 hover:text-green-700 hover:bg-green-50 rounded-lg transition-colors border border-transparent hover:border-green-100" title="Print Matrix">
                        <PrinterIcon class="h-5 w-5" />
                    </button>
                    
                    <button @click="fetchMatrix" title="Refresh Data" class="p-2 text-gray-500 hover:text-green-700 hover:bg-green-50 rounded-lg transition-colors border border-transparent hover:border-green-100">
                        <ArrowPathIcon class="h-5 w-5" :class="{ 'animate-spin': loading }" />
                    </button>

                    <button @click="clearGrade" title="Clear All Assignments" class="p-2 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors border border-transparent hover:border-red-100">
                        <TrashIcon class="h-5 w-5" />
                    </button>

                    <button @click="autoAssign" class="inline-flex items-center px-4 py-2 bg-[#2d5a2d] hover:bg-[#244824] border border-transparent rounded-lg font-semibold text-xs text-white uppercase tracking-widest focus:outline-none focus:ring-2 focus:ring-green-500 focus:ring-offset-2 shadow-sm transition-all">
                        Batch Assign
                    </button>
                </div>
            </div>
        </template>

        <!-- Main Content Area -->
        <div class="py-6 px-4 sm:px-6 lg:px-8 h-[calc(100vh-140px)] flex flex-col print:h-auto print:p-0 print:block">
            
            <!-- Loading State -->
            <div v-if="pageLoading" class="flex-1 flex items-center justify-center print:hidden">
                <div class="flex flex-col items-center gap-4 p-8 bg-white rounded-2xl shadow-sm border border-gray-100">
                    <ArrowPathIcon class="h-10 w-10 text-green-600 animate-spin" />
                    <span class="text-gray-500 font-medium">Loading System Data...</span>
                </div>
            </div>

            <!-- Matrix Card -->
            <div v-else class="bg-white rounded-xl shadow-[0_4px_20px_-4px_rgba(0,0,0,0.1)] border border-gray-200 flex flex-col flex-1 overflow-hidden relative print:shadow-none print:border-none print:overflow-visible">
                
                <!-- Matrix Specific Loading Overlay -->
                <div v-if="loading" class="absolute inset-0 bg-white/60 backdrop-blur-[2px] z-50 flex items-center justify-center transition-all duration-300 print:hidden">
                    <div class="bg-white p-4 rounded-full shadow-xl border border-gray-100">
                        <ArrowPathIcon class="h-8 w-8 text-green-600 animate-spin" />
                    </div>
                </div>

                <!-- Empty State -->
                <div v-if="!selectedGradeId" class="flex-1 flex flex-col items-center justify-center text-gray-400 bg-gray-50/50 print:hidden">
                    <TableCellsIcon class="h-16 w-16 mb-4 opacity-30" />
                    <p class="text-lg font-medium text-gray-500">Select a Grade from the toolbar to view allocations</p>
                </div>

                <!-- The Grid -->
                <div v-else-if="matrixData" class="flex-1 overflow-auto matrix-scrollbar relative bg-white print:overflow-visible">
                    <table class="min-w-full border-separate border-spacing-0 print:border-collapse print:w-full">
                        <thead>
                            <tr>
                                <!-- Sticky Top-Left Corner -->
                                <th class="sticky top-0 left-0 z-30 bg-gray-50 p-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider border-b border-r border-gray-200 shadow-[2px_2px_5px_rgba(0,0,0,0.03)] w-[220px] min-w-[220px] print:static print:shadow-none print:bg-white print:border-black print:border">
                                    Subject \ Class
                                </th>
                                
                                <!-- Sticky Top Class Headers -->
                                <th v-for="cls in matrixData.classes" :key="cls.id" 
                                    class="group sticky top-0 z-20 bg-gray-50 p-3 text-center text-sm font-bold text-gray-700 border-b border-r border-gray-200 min-w-[160px] shadow-[0_2px_5px_rgba(0,0,0,0.03)] print:static print:shadow-none print:bg-white print:border-black print:border">
                                    <div class="flex flex-col items-center gap-1 relative">
                                        <span class="bg-gray-200 px-2 py-0.5 rounded text-xs text-gray-600 print:hidden">Grade {{ matrixData.grade }}</span>
                                        <span @click="renameClass(cls)" class="text-lg cursor-pointer hover:text-green-700 hover:underline decoration-dashed underline-offset-4 decoration-green-300" title="Click to Rename">
                                            {{ cls.name }}
                                        </span>
                                        
                                        <!-- Delete Class Button (Hover) -->
                                        <button @click="deleteClass(cls.id)" class="absolute top-0 right-0 opacity-0 group-hover:opacity-100 p-1 text-red-400 hover:text-red-600 transition-opacity bg-white rounded-full shadow-sm print:hidden" title="Delete Class">
                                            <TrashIcon class="h-4 w-4" />
                                        </button>
                                    </div>
                                </th>

                                <!-- Add Class Column (Sticky) -->
                                <th class="sticky top-0 right-0 z-20 bg-gray-50 p-2 border-b border-gray-200 print:hidden min-w-[120px] text-center shadow-[-2px_0_5px_rgba(0,0,0,0.02)]">
                                    <button 
                                        @click="addSubject"
                                        class="inline-flex items-center px-3 py-1.5 bg-green-100 text-green-700 hover:bg-green-200 border border-green-200 rounded-lg text-xs font-bold transition-colors shadow-sm whitespace-nowrap"
                                        title="Add a missing subject to this grade"
                                    >
                                        <PlusIcon class="w-4 h-4 mr-1" />
                                        Add Subject
                                    </button>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="row in matrixData.matrix" :key="row.subject_id" class="group hover:bg-gray-50/60 transition-colors duration-150 print:hover:bg-transparent">

                                <!-- Sticky Left Subject Column -->
                                <td class="sticky left-0 z-10 bg-white group-hover:bg-gray-50/60 p-3 text-sm font-medium text-gray-900 border-r border-gray-200 shadow-[2px_0_5px_rgba(0,0,0,0.03)] print:static print:shadow-none print:border-black print:border">
                                     <div class="flex items-center gap-3 relative">
                                        <div class="flex-shrink-0 w-2 h-8 rounded-full shadow-sm print:border print:border-black print:bg-gray-300" :style="{ backgroundColor: row.color || '#cbd5e1' }"></div>
                                        <div class="flex flex-col flex-1">
                                            <span class="font-semibold text-gray-800">{{ row.subject_name }}</span>
                                            <span class="text-[10px] text-gray-400 font-mono tracking-wider">{{ row.subject_code }}</span>
                                        </div>
                                        <!-- Delete Subject Button (Hover) -->
                                        <button
                                            @click="removeSubject(row.subject_id, row.subject_name)"
                                            class="opacity-0 group-hover:opacity-100 p-1.5 text-red-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-all print:hidden"
                                            title="Remove Subject from this Grade"
                                        >
                                            <TrashIcon class="h-4 w-4" />
                                        </button>
                                     </div>
                                </td>
                                
                                <!-- Assignment Cells -->
                                <td v-for="cls in matrixData.classes" :key="cls.id" 
                                    class="p-2 border-r border-gray-100 text-center relative h-[70px] align-middle print:border-black print:border"
                                >
                                    <div class="w-full h-full flex items-center justify-center">
                                        
                                        <!-- Assigned Teacher Chip -->
                                        <div v-if="row.allocations[cls.id]" 
                                             class="group/chip relative w-full h-full"
                                        >
                                            <div 
                                                @click="openAssignModal(cls.id, cls.name, row.subject_id, row.subject_name, row.allocations[cls.id])"
                                                class="cursor-pointer w-full h-full rounded-lg bg-green-50 border border-green-100 hover:border-green-300 hover:bg-green-100/80 transition-all flex flex-col items-center justify-center p-1.5 shadow-sm print:bg-transparent print:border-none print:shadow-none"
                                            >
                                                <span class="text-xs font-semibold text-[#1e4420] line-clamp-2 leading-tight print:text-black">
                                                    {{ row.allocations[cls.id].teacher_name }}
                                                </span>
                                            </div>

                                            <!-- Remove Button (Absolute) -->
                                            <button 
                                                @click.stop="removeAssignment(cls.id, row.subject_id)"
                                                class="absolute -top-1.5 -right-1.5 bg-white rounded-full shadow-md border border-gray-200 text-gray-400 hover:text-red-500 hover:border-red-200 p-1 opacity-0 group-hover/chip:opacity-100 transition-all duration-200 scale-90 hover:scale-110 z-10 print:hidden"
                                                title="Remove Assignment"
                                            >
                                                <XMarkIcon class="h-3 w-3" />
                                            </button>
                                        </div>

                                        <!-- Empty State Button -->
                                        <div v-else class="w-full h-full opacity-0 group-hover:opacity-100 hover:!opacity-100 transition-opacity duration-200 print:hidden">
                                            <button 
                                                @click="openAssignModal(cls.id, cls.name, row.subject_id, row.subject_name, null)"
                                                class="w-full h-full rounded-lg border border-dashed border-gray-300 hover:border-green-400 hover:bg-green-50/50 text-gray-300 hover:text-green-600 flex items-center justify-center transition-all duration-200"
                                                title="Assign Teacher"
                                            >
                                                <PlusIcon class="h-5 w-5" />
                                            </button>
                                        </div>
                                    </div>
                                </td>

                                <!-- Add Class Column Cell -->
                                <td class="print:hidden bg-gray-50 border-gray-100 border-b"></td>
                            </tr>
                            
                            <!-- Add Class Row (Footer of Grid) -->
                            <tr class="print:hidden">
                                <td class="sticky left-0 bg-white border-r border-gray-200 shadow-[2px_0_5px_rgba(0,0,0,0.03)]"></td>
                                <td v-for="cls in matrixData.classes" :key="cls.id" class="border-r border-gray-100 bg-gray-50/30"></td>
                                <td class="p-4 text-center">
                                    <button 
                                        @click="addClass"
                                        class="p-2 rounded-full bg-blue-50 text-blue-600 hover:bg-blue-100 hover:text-blue-700 transition-colors shadow-sm"
                                        title="Add New Class"
                                    >
                                        <PlusIcon class="h-6 w-6" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Integration with Modal -->
        <QuickAssignModal 
            :show="showModal"
            @close="showModal = false"
            @assigned="handleAssigned"
            :class-id="modalData.classId"
            :class-name="modalData.className"
            :subject-id="modalData.subjectId"
            :subject-name="modalData.subjectName"
            :current-teacher="modalData.currentTeacher"
        />

    </AuthenticatedLayout>
</template>

<style scoped>
/* Custom Scrollbar */
.matrix-scrollbar::-webkit-scrollbar {
    width: 10px;
    height: 10px;
}
.matrix-scrollbar::-webkit-scrollbar-track {
    background: #f8fafc;
    border-radius: 8px;
}
.matrix-scrollbar::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 8px;
    border: 2px solid #f8fafc;
}
.matrix-scrollbar::-webkit-scrollbar-thumb:hover {
    background: #94a3b8;
}

@media print {
  /* Ensure page fits */
  @page {
    size: landscape;
    margin: 5mm;
  }
  
  /* Reset layout constraints for print */
  .authenticated-layout {
      height: auto !important;
      overflow: visible !important;
  }

  table {
      width: 100%;
      border: 1px solid #000;
  }
}
</style>
