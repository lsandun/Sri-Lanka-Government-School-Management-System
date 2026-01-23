<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, Link } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import SearchableTeacherSelect from '@/Components/SearchableTeacherSelect.vue';

const props = defineProps({
    grade: String,
    className: String,
    subjects: Array, // Expected: [{ subject_name: 'Math', teacher_id: 1, ... }, ...]
    teachers: Array,
});

const form = useForm({
    grade: props.grade,
    class_name: props.className,
    allocations: props.subjects && props.subjects.length > 0 
        ? props.subjects.map(s => ({
            subject_name: s.subject_name,
            teacher_id: s.teacher_id
        }))
        : []
});

// --- Progress Logic ---
const progressPercentage = computed(() => {
    if (form.allocations.length === 0) return 0;
    const assignedCount = form.allocations.filter(a => a.teacher_id !== null).length;
    return Math.round((assignedCount / form.allocations.length) * 100);
});

const assignedCountText = computed(() => {
    const assigned = form.allocations.filter(a => a.teacher_id !== null).length;
    return `${assigned}/${form.allocations.length} Subjects Assigned`;
});

// --- Dynamic Theme Logic ---
const getSubjectTheme = (subjectName) => {
    const name = subjectName ? subjectName.toLowerCase() : '';
    
    if (name.includes('math')) return 'bg-blue-50 border-blue-200 text-blue-700 ring-blue-100';
    if (name.includes('science') || name.includes('env') || name.includes('physics') || name.includes('chem') || name.includes('bio')) return 'bg-green-50 border-green-200 text-green-700 ring-green-100';
    if (name.includes('english') || name.includes('sinhala') || name.includes('tamil') || name.includes('lang')) return 'bg-purple-50 border-purple-200 text-purple-700 ring-purple-100';
    if (name.includes('relig') || name.includes('buddhis')) return 'bg-amber-50 border-amber-200 text-amber-700 ring-amber-100';
    if (name.includes('hist') || name.includes('civic') || name.includes('pol') || name.includes('econ') || name.includes('business')) return 'bg-orange-50 border-orange-200 text-orange-700 ring-orange-100';
    if (name.includes('art') || name.includes('music') || name.includes('danc') || name.includes('media')) return 'bg-pink-50 border-pink-200 text-pink-700 ring-pink-100';
    if (name.includes('tech') || name.includes('ict') || name.includes('eng')) return 'bg-cyan-50 border-cyan-200 text-cyan-700 ring-cyan-100';
    
    return 'bg-white border-gray-200 text-gray-700 ring-gray-100'; // Default
};

const getIconColor = (subjectName) => {
    const name = subjectName ? subjectName.toLowerCase() : '';
    
    if (name.includes('math')) return 'bg-blue-100 text-blue-600';
    if (name.includes('science') || name.includes('env') || name.includes('physics')) return 'bg-green-100 text-green-600';
    if (name.includes('english') || name.includes('sinhala') || name.includes('tamil')) return 'bg-purple-100 text-purple-600';
    if (name.includes('relig') || name.includes('buddhis')) return 'bg-amber-100 text-amber-600';
    if (name.includes('hist') || name.includes('civic')) return 'bg-orange-100 text-orange-600';
    if (name.includes('art') || name.includes('music') || name.includes('danc')) return 'bg-pink-100 text-pink-600';
    if (name.includes('tech') || name.includes('ict')) return 'bg-cyan-100 text-cyan-600';
    
    return 'bg-gray-100 text-gray-600';
};

// --- Actions ---
const addSubject = () => {
    const name = prompt("Enter Subject Name:");
    if (name && name.trim() !== "") {
        form.allocations.push({
            subject_name: name.trim(),
            teacher_id: null
        });
    }
};

const removeSubject = (index) => {
    if(confirm('Are you sure you want to remove this subject?')) {
        form.allocations.splice(index, 1);
    }
};

const submit = () => {
    form.post(route('allocations.store'), {
        preserveScroll: true,
        onSuccess: () => {
            // Optional: Show toast
        }
    });
};
</script>

<template>
    <Head title="Assign Teachers" />

    <AuthenticatedLayout>
        <template #header>
            Assign Teachers - Grade {{ grade }}-{{ className }}
        </template>

        <div class="py-12 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-xl sm:rounded-2xl border border-gray-100 relative">
                
                <!-- Header Section with Progress -->
                <div class="px-8 py-6 border-b border-gray-100 flex flex-col md:flex-row justify-between items-center bg-gray-50/50 gap-4">
                    <div class="flex-1">
                        <h2 class="text-xl font-bold text-gray-800">Subject Allocations</h2>
                        <p class="text-sm text-gray-500">Assign subject teachers for Grade {{ grade }} - Class {{ className }}</p>
                    </div>

                    <!-- Progress Bar -->
                    <div class="w-full md:w-1/3">
                         <div class="flex justify-between text-xs font-bold text-gray-500 mb-1">
                            <span>Progress</span>
                            <span>{{ assignedCountText }}</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2.5 overflow-hidden">
                            <div 
                                class="bg-[#2c5f2d] h-2.5 rounded-full transition-all duration-500 ease-out" 
                                :style="{ width: progressPercentage + '%' }"
                            ></div>
                        </div>
                    </div>

                    <div class="ml-4">
                        <Link :href="route('allocations.index')" class="text-sm text-[#2c5f2d] font-bold hover:underline">
                            &larr; Change Class
                        </Link>
                    </div>
                </div>

                <form @submit.prevent="submit" class="p-8">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <!-- Subject Cards -->
                        <div 
                            v-for="(alloc, index) in form.allocations" 
                            :key="index"
                            class="p-5 rounded-xl border-2 transition-all group relative shadow-sm hover:shadow-md"
                            :class="[getSubjectTheme(alloc.subject_name)]"
                        >
                            <div class="flex items-center justify-between mb-4">
                                <div class="flex items-center">
                                    <div 
                                        class="h-10 w-10 rounded-full flex items-center justify-center font-bold text-lg mr-3 shadow-sm"
                                        :class="getIconColor(alloc.subject_name)"
                                    >
                                        {{ alloc.subject_name ? alloc.subject_name.charAt(0) : '?' }}
                                    </div>
                                    <h3 class="font-bold text-lg truncate max-w-[150px]" :title="alloc.subject_name">{{ alloc.subject_name }}</h3>
                                </div>
                                <button type="button" @click="removeSubject(index)" class="text-gray-400 hover:text-red-500 transition-colors" title="Remove Subject">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                        <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            </div>
                            
                            <!-- Searchable Select Component -->
                            <SearchableTeacherSelect 
                                v-model="alloc.teacher_id" 
                                :teachers="teachers"
                                :target-subject="alloc.subject_name"
                            />
                        </div>

                        <!-- Add New Subject Button -->
                        <button 
                            type="button"
                            @click="addSubject"
                            class="p-5 rounded-xl border-2 border-dashed border-gray-300 text-gray-400 hover:border-[#2c5f2d] hover:text-[#2c5f2d] hover:bg-green-50/50 transition-all flex flex-col items-center justify-center h-full min-h-[160px] group"
                        >
                            <div class="h-12 w-12 rounded-full bg-gray-100 group-hover:bg-white text-gray-400 group-hover:text-[#2c5f2d] flex items-center justify-center font-bold text-2xl mb-2 transition-colors shadow-sm">
                                +
                            </div>
                            <span class="font-bold">Add Another Subject</span>
                        </button>
                    </div>

                    <!-- Save Actions -->
                    <div class="mt-8 pt-6 border-t border-gray-100 flex flex-col sm:flex-row justify-between items-center sticky bottom-0 bg-white/95 backdrop-blur-sm p-4 -mx-8 -mb-8 shadow-[0_-4px_6px_-1px_rgba(0,0,0,0.1)] z-10">
                        <div class="text-sm text-gray-500 italic mb-4 sm:mb-0">
                            * Changes are not saved until you click 'Save Class Allocations'
                        </div>
                        <button 
                            type="button"
                            @click="submit"
                            :disabled="form.processing"
                            class="w-full sm:w-auto px-8 py-3 bg-[#2c5f2d] text-white font-bold rounded-xl shadow-lg hover:shadow-xl hover:bg-[#1e4420] transition-all transform hover:-translate-y-0.5 disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center"
                        >
                            <svg v-if="form.processing" class="animate-spin -ml-1 mr-3 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            {{ form.processing ? 'Saving...' : 'Save Class Allocations' }}
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </AuthenticatedLayout>
</template>
