<script setup>
defineProps({
    size: {
        type: String,
        default: 'small',
    },
});
</script>

<template>
    <el-tag :size="size" effect="plain" class="cmi-tag">CMI</el-tag>
</template>

<style scoped>
/* Element Plus has no purple tag type, so its CSS variables are overridden. */
.cmi-tag {
    --el-tag-bg-color: #f3e8ff;
    --el-tag-border-color: #e9d5ff;
    --el-tag-text-color: #7e22ce;
}
</style>
