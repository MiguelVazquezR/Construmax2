<script setup>
import { ref, watch } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { debounce } from 'lodash';
import { ElMessageBox, ElMessage } from 'element-plus';
import { 
    Search, 
    Plus, 
    MoreFilled, 
    View, 
    Edit, 
    Delete,
    Location,
    StarFilled,
    Filter,
    RefreshRight,
    InfoFilled
} from '@element-plus/icons-vue';
import { usePermissions } from '@/Composables/usePermissions';
import CmiTag from '@/Components/Users/CmiTag.vue';
import TechnicianDismissDialog from '@/Components/Technicians/TechnicianDismissDialog.vue';

const { can } = usePermissions();

const props = defineProps({
    technicians: Object, // Paginado
    filters: Object,
    states: Array,      // Lista de estados únicos
    specialties: Array, // Lista de especialidades (Array simple de strings)
});

// Tab activo: 'active' o 'trashed'
const activeTab = ref(props.filters.trashed ? 'trashed' : 'active');

// Filtros Reactivos
const search = ref(props.filters.search || '');
const filterState = ref(props.filters.state || '');

// Filtro interno / externo ('' = todos)
const filterInternal = ref(
    props.filters.is_internal !== undefined && props.filters.is_internal !== null && props.filters.is_internal !== ''
        ? String(props.filters.is_internal)
        : ''
);

// Filtro Especialidad: Ahora es un array para soportar múltiples
const filterSpecialty = ref(props.filters.specialty || []); 

const perPage = ref(parseInt(props.filters.perPage) || 10);

// Diálogo de baja con fecha (técnicos internos)
const dismissDialog = ref(null);

// Configuración de Colores Semáforo para Rating
const ratingColors = ref({
    3: '#F56C6C',   // Rojo para <= 3
    4.5: '#E6A23C', // Naranja/Amarillo para <= 4.5
    5: '#67C23A',   // Verde para > 4.5 (hasta 5)
});

// Función centralizada para actualizar filtros
const updateParams = () => {
    return {
        search: search.value,
        state: filterState.value,
        is_internal: filterInternal.value === '' ? undefined : filterInternal.value,
        specialty: filterSpecialty.value,
        perPage: perPage.value,
        trashed: activeTab.value === 'trashed' ? true : undefined,
    };
};

// Búsqueda con Debounce (solo para texto)
const handleSearch = debounce(() => {
    router.get(route('technicians.index'), updateParams(), {
        preserveState: true,
        replace: true,
    });
}, 300);

// Filtros directos (Selects y Paginación)
const applyFilter = () => {
    router.get(route('technicians.index'), updateParams(), {
        preserveState: true,
        preserveScroll: true,
    });
};

const handlePageChange = (val) => {
    router.get(route('technicians.index'), { ...updateParams(), page: val }, {
        preserveState: true,
        preserveScroll: true,
    });
};

// Cambio de tab
const handleTabChange = (tabName) => {
    activeTab.value = tabName;
    router.get(route('technicians.index'), {
        ...updateParams(),
        trashed: tabName === 'trashed' ? true : undefined,
        page: 1,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};

// Navegación
const handleRowClick = (row) => {
    router.visit(route('technicians.show', row.id));
};

// Acciones
const deleteTechnician = (technician) => {
    // Internal technicians are paid through payroll: their dismissal asks for the
    // termination date (same behaviour as collaborators in Users).
    if (technician.is_internal) {
        dismissDialog.value?.open(technician);
        return;
    }

    ElMessageBox.confirm(
        `¿Dar de baja al técnico "${technician.user.name}"? Su usuario será desactivado y aparecerá en la pestaña "Eliminados". Todo su historial (tickets, tareas, pagos y presupuestos) se conservará intacto para mantener la trazabilidad del sistema. Podrá reactivarse en cualquier momento.`,
        'Dar de baja técnico',
        {
            confirmButtonText: 'Dar de baja',
            cancelButtonText: 'Cancelar',
            type: 'warning',
        }
    )
    .then(() => {
        router.delete(route('technicians.destroy', technician.id), {
             onSuccess: () => {
                ElMessage({ type: 'success', message: 'Técnico dado de baja correctamente. Su historial y trazabilidad se conservan.' });
            }
        });
    })
    .catch(() => {});
};

const restoreTechnician = (technician) => {
    ElMessageBox.confirm(
        `¿Reactivar al técnico "${technician.user.name}"? Volverá a operar normalmente y, si tenía fecha de baja en nómina, se limpiará para que vuelva a aparecer en los periodos.`,
        'Reactivar técnico',
        {
            confirmButtonText: 'Reactivar',
            cancelButtonText: 'Cancelar',
            type: 'info',
        }
    )
    .then(() => {
        router.patch(route('technicians.restore', technician.id), {}, {
            onSuccess: () => {
                ElMessage({ type: 'success', message: 'Técnico reactivado correctamente.' });
            }
        });
    })
    .catch(() => {});
};

const getStatusColor = (status) => {
    const map = {
        'Activo': 'success',
        'Inactivo': 'info',
        'En revisión': 'warning',
        'Vetado': 'danger',
        'Eliminado': 'danger'
    };
    return map[status] || 'info';
};

// Watchers para inputs de texto
watch(search, () => {
    handleSearch();
});
</script>

<template>
    <AppLayout title="Gestión de técnicos">
        <div class="space-y-4">

            <!-- Tabs: Activos / Eliminados -->
            <el-tabs v-model="activeTab" @tab-change="handleTabChange">
                <el-tab-pane label="Activos" name="active" />
                <el-tab-pane label="Eliminados" name="trashed" />
            </el-tabs>

            <!-- Banner informativo para pestaña de eliminados -->
            <el-alert
                v-if="activeTab === 'trashed'"
                type="info"
                :closable="false"
                show-icon
                class="!mb-4"
            >
                <template #title>
                    <div class="flex items-center gap-2">
                        <el-icon><InfoFilled /></el-icon>
                        <span>Estos técnicos fueron dados de baja. Su historial de tickets, tareas, pagos y presupuestos se conserva intacto para mantener la trazabilidad del sistema.</span>
                    </div>
                </template>
            </el-alert>

            <!-- Barra de Herramientas y Filtros -->
            <div class="bg-white dark:bg-[#1e1e20] p-4 rounded-lg shadow-sm border border-gray-100 dark:border-[#2b2b2e]">
                <div class="flex flex-col lg:flex-row justify-between items-center gap-4">
                    
                    <!-- Filtros (Izquierda) -->
                    <div class="flex flex-col sm:flex-row gap-3 w-full lg:w-3/4">
                        <!-- Buscador -->
                        <el-input
                            v-model="search"
                            placeholder="Buscar por nombre, RFC..."
                            clearable
                            :prefix-icon="Search"
                            class="w-full sm:w-1/4"
                        />
                        
                        <!-- Filtro Estado -->
                        <el-select 
                            v-model="filterState" 
                            placeholder="Ubicación (Estado)" 
                            clearable 
                            class="w-full sm:w-1/5"
                            @change="applyFilter"
                        >
                            <template #prefix><el-icon><Location /></el-icon></template>
                            <el-option v-for="st in states" :key="st" :label="st" :value="st" />
                        </el-select>

                        <!-- Filtro Interno / Externo -->
                        <el-select
                            v-model="filterInternal"
                            placeholder="Tipo de técnico"
                            clearable
                            class="w-full sm:w-1/5"
                            @change="applyFilter"
                        >
                            <el-option label="Internos" value="1" />
                            <el-option label="Externos" value="0" />
                        </el-select>

                        <!-- Filtro Especialidad (MÚLTIPLE) -->
                        <el-select 
                            v-model="filterSpecialty" 
                            placeholder="Especialidad (Múltiple)" 
                            clearable 
                            multiple
                            collapse-tags
                            collapse-tags-tooltip
                            class="w-full sm:w-1/4"
                            @change="applyFilter"
                        >
                            <template #prefix><el-icon><Filter /></el-icon></template>
                            <el-option v-for="sp in specialties" :key="sp" :label="sp" :value="sp" />
                        </el-select>
                    </div>

                    <!-- Acciones (Derecha) -->
                    <div class="flex gap-2 w-full lg:w-auto justify-end items-center">
                        <span class="text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">Registros por página:</span>
                        <el-select v-model="perPage" style="width: 90px" @change="applyFilter">
                            <el-option label="10" :value="10" />
                            <el-option label="20" :value="20" />
                            <el-option label="50" :value="50" />
                        </el-select>
                        <Link v-if="can('technicians.create') && activeTab === 'active'" :href="route('technicians.create')">
                            <el-button type="primary" color="#f26c17" :icon="Plus">
                                Nuevo
                            </el-button>
                        </Link>
                    </div>
                </div>
            </div>

            <!-- TABLA Y LISTADO -->
            <div class="bg-white dark:bg-[#1e1e20] rounded-lg shadow-sm border border-gray-100 dark:border-[#2b2b2e] overflow-hidden">
                
                <!-- VISTA DE ESCRITORIO -->
                <div class="hidden md:block">
                    <el-table 
                        :data="technicians.data" 
                        style="width: 100%" 
                        stripe
                        @row-click="handleRowClick"
                        row-class-name="cursor-pointer hover:bg-gray-50 dark:hover:bg-[#27272a] transition-colors"
                    >
                        <el-table-column prop="id" label="ID" width="60" />
                        
                        <!-- Perfil -->
                        <el-table-column label="Técnico" min-width="260">
                            <template #default="scope">
                                <div class="flex items-center gap-3">
                                    <el-avatar :size="36" :src="scope.row.user.profile_photo_url" class="border border-gray-200">
                                        {{ scope.row.user.name.charAt(0) }}
                                    </el-avatar>
                                    <div class="flex flex-col">
                                        <span class="font-bold text-gray-800 dark:text-gray-200 text-sm flex items-center gap-1">
                                            {{ scope.row.user.name }}
                                            <el-tag v-if="scope.row.is_internal" size="small" type="info" effect="plain" class="ml-1 scale-90">Interno</el-tag>
                                            <CmiTag v-if="scope.row.user.is_cmi" class="ml-1" />
                                        </span>
                                        <span class="text-xs text-gray-500">{{ scope.row.user.email }}</span>
                                    </div>
                                </div>
                            </template>
                        </el-table-column>

                        <!-- Nivel -->
                        <el-table-column label="Nivel" width="130" align="center">
                            <template #default="scope">
                                <el-tag
                                    :type="scope.row.level === 'Encargado' ? 'primary' : 'warning'"
                                    size="small"
                                    effect="dark"
                                    class="w-full text-center"
                                >
                                    {{ scope.row.level }}
                                </el-tag>
                            </template>
                        </el-table-column>

                        <!-- Ubicación -->
                        <el-table-column label="Ubicación" min-width="150">
                            <template #default="scope">
                                <div class="flex items-center text-gray-600 dark:text-gray-400 text-sm">
                                    <el-icon class="mr-1"><Location /></el-icon>
                                    {{ scope.row.city }}, {{ scope.row.state }}
                                </div>
                            </template>
                        </el-table-column>

                        <!-- Especialidades -->
                        <el-table-column label="Especialidades" min-width="200">
                            <template #default="scope">
                                <div class="flex flex-wrap gap-1">
                                    <el-tag 
                                        v-for="(spec, index) in (scope.row.specialties || []).slice(0, 2)" 
                                        :key="index" 
                                        size="small" 
                                        effect="light"
                                        class="!border-none !bg-gray-100 !text-gray-600 dark:bg-gray-700 dark:text-gray-300"
                                    >
                                        {{ spec }}
                                    </el-tag>
                                    <el-tag v-if="(scope.row.specialties || []).length > 2" size="small" type="info" effect="plain">
                                        +{{ scope.row.specialties.length - 2 }}
                                    </el-tag>
                                    <span v-if="!scope.row.specialties?.length" class="text-xs text-gray-400 italic">Sin etiquetas</span>
                                </div>
                            </template>
                        </el-table-column>

                        <!-- Calificación SEMÁFORO -->
                        <el-table-column label="Rating" width="180">
                            <template #default="scope">
                                <el-rate
                                    v-model="scope.row.rating_avg"
                                    disabled
                                    show-score
                                    size="small"
                                    :colors="ratingColors" 
                                    score-template="{value}"
                                />
                            </template>
                        </el-table-column>

                        <!-- Estatus -->
                        <el-table-column label="Estatus" width="120" align="center">
                            <template #default="scope">
                                <el-tag :type="getStatusColor(scope.row.status)" size="small" effect="dark" class="w-full text-center">
                                    {{ scope.row.status }}
                                </el-tag>
                            </template>
                        </el-table-column>

                        <el-table-column label="Acciones" width="100" align="center" fixed="right">
                            <template #default="scope">
                                <div @click.stop>
                                    <el-dropdown trigger="click">
                                        <span class="el-dropdown-link cursor-pointer p-2 hover:bg-gray-100 dark:hover:bg-gray-800 rounded-full transition display-inline-block">
                                            <el-icon><MoreFilled /></el-icon>
                                        </span>
                                        <template #dropdown>
                                            <Link :href="route('technicians.show', scope.row.id)">
                                                <el-dropdown-item :icon="View">Ver perfil</el-dropdown-item>
                                            </Link>
                                            <Link v-if="can('technicians.edit') && activeTab === 'active'" :href="route('technicians.edit', scope.row.id)">
                                                <el-dropdown-item :icon="Edit">Editar</el-dropdown-item>
                                            </Link>
                                            <!-- Reactivar (en eliminados o cuando el usuario fue desactivado por baja) -->
                                            <el-dropdown-item v-if="activeTab === 'trashed' || (activeTab === 'active' && !scope.row.user.is_active)" :icon="RefreshRight" class="text-green-500" @click="restoreTechnician(scope.row)">
                                                Reactivar
                                            </el-dropdown-item>
                                            <!-- Dar de baja (solo en pestaña activos y con el usuario activo) -->
                                            <el-dropdown-item v-if="can('technicians.delete') && activeTab === 'active' && scope.row.user.is_active" divided :icon="Delete" class="text-red-500" @click="deleteTechnician(scope.row)">
                                                Dar de baja
                                            </el-dropdown-item>
                                        </template>
                                    </el-dropdown>
                                </div>
                            </template>
                        </el-table-column>
                    </el-table>
                </div>

                <!-- VISTA MÓVIL (Tarjetas) -->
                <div class="md:hidden">
                    <div v-for="tech in technicians.data" :key="tech.id" class="p-4 border-b border-gray-100 dark:border-[#2b2b2e] last:border-0 hover:bg-gray-50 dark:hover:bg-[#252529] transition-colors cursor-pointer" @click="handleRowClick(tech)">
                        <div class="flex justify-between items-start mb-3">
                            <div class="flex items-center gap-3">
                                <el-avatar :size="40" :src="tech.user.profile_photo_url" class="border border-gray-200">
                                    {{ tech.user.name.charAt(0) }}
                                </el-avatar>
                                <div>
                                    <h3 class="font-bold text-gray-800 dark:text-gray-200 text-sm flex items-center gap-2">
                                        {{ tech.user.name }}
                                        <CmiTag v-if="tech.user.is_cmi" />
                                        <el-tag
                                            v-if="tech.level"
                                            size="small"
                                            :type="tech.level === 'Encargado' ? 'primary' : 'warning'"
                                            effect="dark"
                                            class="!h-5 !text-[10px]"
                                        >
                                            {{ tech.level }}
                                        </el-tag>
                                        <!-- Estrella con color dinámico manual para móvil -->
                                        <el-icon v-if="tech.rating_avg >= 4.5" color="#67C23A" size="14"><StarFilled /></el-icon>
                                        <el-icon v-else-if="tech.rating_avg >= 3" color="#E6A23C" size="14"><StarFilled /></el-icon>
                                        <el-icon v-else color="#F56C6C" size="14"><StarFilled /></el-icon>
                                    </h3>
                                    <p class="text-xs text-gray-500 flex items-center gap-1">
                                        <el-icon><Location /></el-icon> {{ tech.city }}, {{ tech.state }}
                                    </p>
                                </div>
                            </div>
                            <el-tag :type="getStatusColor(tech.status)" size="small" effect="dark">
                                {{ tech.status }}
                            </el-tag>
                        </div>
                        
                        <div class="flex flex-wrap gap-1 mb-3">
                            <el-tag 
                                v-for="(spec, idx) in (tech.specialties || []).slice(0, 3)" 
                                :key="idx" 
                                size="small" 
                                class="!border-none bg-gray-100 text-gray-600"
                            >
                                {{ spec }}
                            </el-tag>
                        </div>

                        <div class="flex justify-end gap-2 pt-2 border-t border-gray-50 dark:border-gray-800" @click.stop>
                            <Link :href="route('technicians.show', tech.id)">
                                <el-button size="small" :icon="View" circle plain />
                            </Link>
                            <Link v-if="can('technicians.edit') && activeTab === 'active'" :href="route('technicians.edit', tech.id)">
                                <el-button size="small" :icon="Edit" circle />
                            </Link>
                            <el-button v-if="activeTab === 'trashed' || (activeTab === 'active' && !tech.user.is_active)" size="small" type="success" :icon="RefreshRight" circle @click="restoreTechnician(tech)" />
                            <el-button v-if="can('technicians.delete') && activeTab === 'active' && tech.user.is_active" size="small" type="danger" :icon="Delete" circle @click="deleteTechnician(tech)" />
                        </div>
                    </div>
                </div>

                <!-- Footer Paginación -->
                <div class="flex flex-col sm:flex-row justify-between items-center p-4 bg-gray-50 dark:bg-[#252529] border-t border-gray-100 dark:border-[#2b2b2e]">
                    <div class="text-xs text-gray-500 mb-3 sm:mb-0">
                        Mostrando {{ technicians.from }} a {{ technicians.to }} de {{ technicians.total }} registros
                    </div>
                    
                    <el-pagination
                        v-model:current-page="technicians.current_page"
                        :page-size="technicians.per_page"
                        :total="technicians.total"
                        layout="prev, pager, next"
                        background
                        @current-change="handlePageChange"
                        class="!p-0"
                    />
                </div>
            </div>
        </div>

        <!-- Diálogo de baja con fecha (técnicos internos) -->
        <TechnicianDismissDialog ref="dismissDialog" />
    </AppLayout>
</template>

<style scoped>
:deep(.el-table .cursor-pointer) {
    cursor: pointer;
}

.el-dropdown-link:focus {
    outline: none;
}

:deep(.el-dropdown-menu__item a) {
    display: flex;
    align-items: center;
    width: 100%;
    color: inherit;
    text-decoration: none;
}
</style>